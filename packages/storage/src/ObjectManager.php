<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Alcaeus\Metadata\Codec\HydratingCodec;
use Alcaeus\Metadata\Exception\Reference\MissingIdentifier;
use Alcaeus\Metadata\Exception\Store\StoreClassMismatch;
use Alcaeus\Metadata\FieldMetadata;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\ReadsIdentifiers;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Alcaeus\Metadata\StoreMetadata;
use Alcaeus\Metadata\Type\ReferenceType;
use Alcaeus\Storage\Adapter\BatchReader;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Adapter\Transactional;
use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Exception\DuplicateIdentifier;
use Alcaeus\Storage\Exception\FlushFailed;
use Alcaeus\Storage\Exception\IdentifierChanged;
use Alcaeus\Storage\Exception\NotManaged;
use Alcaeus\Storage\Exception\NotReadable;
use Alcaeus\Storage\Exception\NotWritable;
use Alcaeus\Storage\Exception\ObjectNotFound;
use Alcaeus\Storage\Exception\StoreMismatch;
use Alcaeus\Storage\Exception\UnmanageableClass;
use Alcaeus\Storage\Exception\UnpersistedReference;
use ReflectionClass;
use Symfony\Component\TypeInfo\Type;
use Throwable;
use WeakMap;

use function array_fill_keys;
use function array_filter;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_reverse;
use function array_values;
use function assert;
use function count;
use function is_object;
use function json_encode;
use function serialize;
use function spl_object_id;
use function sprintf;
use function unserialize;

use const ARRAY_FILTER_USE_KEY;

/**
 * Reads and writes objects, and keeps track of their identity: there is one object per store and identifier. It holds on
 * to every object it has seen, so it is meant to be short-lived
 *
 * Nothing is written until flush(), which writes the new objects, the changes to loaded ones and the removals
 */
final class ObjectManager implements ReferenceResolver
{
    use ReadsIdentifiers {
        getIdentifier as private readIdentifier;
    }

    /** @var array<string, array<string, object>> Objects by store and key */
    private array $objects = [];

    /** @var WeakMap<object, ManagedObject> */
    private WeakMap $managed;

    /** @var array<string, array<string, object>> Objects that have not been read yet, by store and key */
    private array $unread = [];

    /** @var array<string, HydratingCodec> */
    private array $codecs = [];

    /** @var array<int, object> New objects by object ID, in the order they were persisted */
    private array $new = [];

    /** Set while the fields of an object are encoded for a flush */
    private ?References $references = null;

    /** @internal Use Storage::createObjectManager() */
    public function __construct(private readonly Storage $storage)
    {
        $this->managed = new WeakMap();
    }

    /**
     * Returns the object with the identifier, or null if there is none. An object the manager already knows is returned
     * without reading it again
     *
     * @param mixed $identifier The PHP value of the identifier
     */
    public function find(string $storeName, mixed $identifier): ?object
    {
        $key = $this->key($storeName, $identifier);
        $object = $this->objects[$storeName][$key] ?? null;

        if ($object !== null) {
            if ($this->managed[$object]->state === ObjectState::Removed) {
                return null;
            }

            try {
                // A reference may not have been loaded yet, and there may be nothing to load
                return $this->reflectionClass($storeName)->initializeLazyObject($object);
            } catch (ObjectNotFound) {
                return null;
            }
        }

        $record = $this->read($storeName, $identifier);

        return $record === null ? null : $this->hydrate($storeName, $record);
    }

    /**
     * Returns the objects that a query of the store's adapter matches. The store is read, so objects that were persisted
     * but not flushed are not found. Objects the manager already knows are returned unchanged, and removed ones are left
     * out
     *
     * @return list<object>
     */
    public function findBy(string $storeName, Query $query): array
    {
        $objects = [];
        foreach ($this->reader($storeName)->findBy($query) as $record) {
            $object = $this->hydrate($storeName, $record);
            if ($this->managed[$object]->state === ObjectState::Removed) {
                continue;
            }

            $objects[] = $object;
        }

        return $objects;
    }

    /**
     * Returns the object for a record read from a store, such as by a query of the adapter's own client. If the manager
     * already knows the object, it is returned as it is
     */
    public function hydrate(string $storeName, mixed $record): object
    {
        $identifier = $this->codec($storeName)->decodeIdentifier($record);
        $key = $this->key($storeName, $identifier);
        $object = $this->objects[$storeName][$key] ?? null;
        $isNew = $object === null;
        $object ??= $this->createReference($storeName, $identifier, $key);

        $class = $this->reflectionClass($storeName);
        if (! $class->isUninitializedLazyObject($object)) {
            return $object;
        }

        $this->managed[$object]->record = $record;
        unset($this->unread[$storeName][$key]);

        try {
            $class->initializeLazyObject($object);
        } catch (Throwable $exception) {
            // Nothing is known about an object that could not be hydrated
            if ($isNew) {
                unset($this->objects[$storeName][$key], $this->managed[$object]);
            } else {
                $this->unread[$storeName][$key] = $object;
            }

            throw $exception;
        } finally {
            if (isset($this->managed[$object])) {
                $this->managed[$object]->record = null;
            }
        }

        return $object;
    }

    /**
     * Marks a new object to be inserted by the next flush. Objects it refers to are not persisted along with it
     */
    public function persist(string $storeName, object $object): void
    {
        $managed = $this->managed[$object] ?? null;
        if ($managed !== null && $managed->state !== ObjectState::Gone && $managed->state !== ObjectState::Missing) {
            if ($managed->storeName !== $storeName) {
                throw new StoreMismatch($storeName, $managed->storeName);
            }

            if ($managed->state === ObjectState::Removed) {
                $managed->state = ObjectState::Managed;
            }

            return;
        }

        $className = $this->storage->registry->getStore($storeName)->className;
        if ($object::class !== $className) {
            throw new StoreClassMismatch($storeName, $object::class, $className);
        }

        $this->writer($storeName);

        // A reference to a record that does not exist has no values to write
        if ($managed !== null && $this->reflectionClass($storeName)->isUninitializedLazyObject($object)) {
            throw new ObjectNotFound($storeName, $managed->identifier);
        }

        $field = $this->identifierField($storeName);
        $identifier = $field->property->isInitialized($object) ? $field->getValue($object) : null;
        if ($identifier === null) {
            throw new MissingIdentifier($className);
        }

        $key = $this->key($storeName, $identifier);
        if (isset($this->objects[$storeName][$key])) {
            throw new DuplicateIdentifier($identifier);
        }

        $this->objects[$storeName][$key] = $object;
        $this->managed[$object] = new ManagedObject($storeName, $identifier, $key, ObjectState::New);
        $this->new[spl_object_id($object)] = $object;
    }

    /** Marks an object to be deleted by the next flush. A new object is simply forgotten */
    public function remove(object $object): void
    {
        $managed = $this->managed[$object] ?? null;
        if ($managed === null || $managed->state === ObjectState::Gone || $managed->state === ObjectState::Missing) {
            throw new NotManaged($object::class);
        }

        if ($managed->state === ObjectState::New) {
            $this->forget($object, $managed);

            return;
        }

        $this->writer($managed->storeName);
        $managed->state = ObjectState::Removed;
    }

    /**
     * Writes all new, changed and removed objects. Problems that can be found beforehand are reported before anything is
     * written. If writing fails, FlushFailed says what was written, and the rest is still to be written: the next flush
     * tries again. Writes to one transaction scope that follow each other run in one transaction, but a flush across
     * scopes is not atomic
     */
    public function flush(): void
    {
        $writes = $this->planWrites();

        /** @var list<string> $written */
        $written = [];

        try {
            foreach ($this->groupByTransaction($writes) as [$adapter, $group]) {
                $this->runGroup($adapter, $group, $written);
            }
        } catch (Throwable $exception) {
            throw new FlushFailed($written, $exception);
        }
    }

    /**
     * @param StoreMetadata<T> $store
     *
     * @return T
     *
     * @template T of object
     */
    public function getReference(StoreMetadata $store, mixed $identifier, MetadataRegistry $registry): object
    {
        $key = $this->key($store->name, $identifier);

        $object = $this->objects[$store->name][$key] ?? $this->createReference($store->name, $identifier, $key);
        assert($object instanceof $store->className);

        return $object;
    }

    /**
     * @param StoreMetadata<T> $store
     * @param T                $object
     *
     * @template T of object
     */
    public function getIdentifier(StoreMetadata $store, object $object, MetadataRegistry $registry): mixed
    {
        $managed = $this->managed[$object] ?? null;
        if ($managed === null) {
            if ($this->references?->requirePersisted) {
                throw new UnpersistedReference($object::class, $store->name);
            }

            return $this->readIdentifier($store, $object, $registry);
        }

        if ($managed->storeName !== $store->name) {
            throw new StoreMismatch($store->name, $managed->storeName);
        }

        if ($this->references === null) {
            return $managed->identifier;
        }

        // A reference to a deleted or missing record may be kept, but no new one can be written
        if (
            ($managed->state === ObjectState::Gone || $managed->state === ObjectState::Missing)
            && $this->references->requirePersisted
            && ! isset($this->references->known[spl_object_id($object)])
        ) {
            throw new UnpersistedReference($object::class, $store->name);
        }

        $this->references->add($object);

        // Left empty until the referenced object has been written
        return isset($this->references->deferred[spl_object_id($object)])
            ? null
            : $managed->identifier;
    }

    /**
     * The reflection that the metadata of a store's class holds
     *
     * @return ReflectionClass<object>
     */
    private function reflectionClass(string $storeName): ReflectionClass
    {
        return $this->storage->registry->getMetadata($this->storage->registry->getStore($storeName)->className)->class;
    }

    /** Creates an object that is only loaded once something other than its identifier is accessed */
    private function createReference(string $storeName, mixed $identifier, string $key): object
    {
        $metadata = $this->storage->registry->getMetadata($this->storage->registry->getStore($storeName)->className);
        $managed = new ManagedObject($storeName, $identifier, $key);

        $object = $metadata->class->newLazyGhost(fn (object $object) => $this->load($object, $managed));
        $this->identifierField($storeName)->setValue($object, $identifier);

        // Without any other property there is nothing to load
        if (! $metadata->class->isUninitializedLazyObject($object)) {
            $managed->stored = new StoredState();
        } else {
            $this->unread[$storeName][$key] = $object;
        }

        $this->managed[$object] = $managed;
        $this->objects[$storeName][$key] = $object;

        return $object;
    }

    private function load(object $object, ManagedObject $managed): void
    {
        $record = $managed->record ?? $this->readReference($managed);
        if ($record === null) {
            // Stays in the identity map: objects refer to it, so no other one may take its identifier
            $managed->state = ObjectState::Missing;
            unset($this->unread[$managed->storeName][(string) $managed->key]);

            throw new ObjectNotFound($managed->storeName, $managed->identifier);
        }

        $this->codec($managed->storeName)->hydrate($object, $record);
        // The record of a missing reference may have been written elsewhere since
        if ($managed->state === ObjectState::Missing) {
            $managed->state = ObjectState::Managed;
        }

        unset($this->unread[$managed->storeName][(string) $managed->key]);

        // Taken from the encoded object, as loose decoding would make unchanged objects look changed
        [$fields, $references] = $this->encodeFields($object, $managed->storeName, new References(requirePersisted: false));
        $managed->stored = new StoredState(
            $this->snapshot($managed->storeName, $fields),
            $references,
            $this->nullableReferences($object, $managed->storeName),
        );
    }

    /**
     * Reads the record of a referenced object. Where the location can, the records of all other objects of the store
     * that are still to be read come along, so that accessing them does not take a query each
     */
    private function readReference(ManagedObject $managed): mixed
    {
        $storeName = $managed->storeName;
        $adapter = $this->reader($storeName);
        $unread = $this->unread[$storeName] ?? [];

        if (! $adapter instanceof BatchReader || count($unread) < 2 || ! isset($unread[(string) $managed->key])) {
            return $this->read($storeName, $managed->identifier);
        }

        $codec = $this->codec($storeName);
        $property = $this->identifierField($storeName)->propertyName;
        $identifiers = [];
        foreach ($unread as $object) {
            $identifiers[] = $codec->fieldCodec($property)->encode($this->managed[$object]->identifier);
        }

        foreach ($adapter->findMany($codec->storedFieldName($property), $identifiers) as $record) {
            $object = $unread[$this->key($storeName, $codec->decodeIdentifier($record))] ?? null;
            if ($object === null) {
                continue;
            }

            $this->managed[$object]->record = $record;
        }

        // Objects without a record are read on their own when accessed, which reports that there is none
        unset($this->unread[$storeName]);

        return $managed->record;
    }

    private function read(string $storeName, mixed $identifier): mixed
    {
        $adapter = $this->reader($storeName);
        $codec = $this->codec($storeName);
        $property = $this->identifierField($storeName)->propertyName;

        return $adapter->find($codec->storedFieldName($property), $codec->fieldCodec($property)->encode($identifier));
    }

    /** Built from the identifier as stored, so that identifiers such as an ObjectId or a Uuid can be compared */
    private function key(string $storeName, mixed $identifier): string
    {
        $property = $this->identifierField($storeName)->propertyName;

        return serialize($this->codec($storeName)->fieldCodec($property)->encode($identifier));
    }

    private function identifierField(string $storeName): FieldMetadata
    {
        $className = $this->storage->registry->getStore($storeName)->className;

        return $this->storage->registry->getMetadata($className)->identifier
            ?? throw new UnmanageableClass($className);
    }

    private function codec(string $storeName): HydratingCodec
    {
        return $this->codecs[$storeName] ??= $this->storage->registry->getCodec($storeName, $this);
    }

    /**
     * Checks everything that can be checked before writing, and returns the writes in the order they have to happen
     *
     * @return list<Write>
     */
    private function planWrites(): array
    {
        $inserts = $this->planInserts();

        $updates = [];
        $removed = [];
        foreach ($this->objects as $storeName => $objects) {
            foreach ($objects as $object) {
                $managed = $this->managed[$object];
                if ($managed->state === ObjectState::Removed) {
                    $removed[spl_object_id($object)] = $object;
                } elseif ($managed->stored !== null) {
                    $this->assertIdentifierUnchanged($object, $managed);
                    if (! $this->hasChanges($object, $managed)) {
                        continue;
                    }

                    $this->writer($storeName);
                    $updates[] = new Write(WriteType::Update, $object, $managed);
                }
            }
        }

        // References that were left empty to break a cycle are written once all objects exist
        foreach ($inserts as $insert) {
            if ($insert->deferred === []) {
                continue;
            }

            $updates[] = new Write(WriteType::Update, $insert->object, $insert->managed);
        }

        return [...$inserts, ...$updates, ...$this->planDeletes($removed)];
    }

    /** @return list<Write> */
    private function planInserts(): array
    {
        $references = [];
        foreach ($this->new as $id => $object) {
            $this->assertIdentifierUnchanged($object, $this->managed[$object]);

            $storeName = $this->managed[$object]->storeName;
            [, $found] = $this->encodeFields($object, $storeName, new References());
            $nullable = $this->nullableReferences($object, $storeName);

            foreach ($found->counts as $target => $count) {
                if (! isset($this->new[$target])) {
                    continue;
                }

                // A record can refer to itself, as its identifier is known beforehand
                if ($target === $id) {
                    continue;
                }

                $references[$id][$target] = count(array_keys($nullable, $this->new[$target], true)) === $count;
            }
        }

        $inserts = [];
        foreach (ReferenceOrder::sort($this->new, $references, $this->storage->registry) as [$id, $deferred]) {
            $inserts[] = new Write(
                WriteType::Insert,
                $this->new[$id],
                $this->managed[$this->new[$id]],
                array_values(array_map(fn (int $target) => $this->new[$target], $deferred)),
            );
        }

        return $inserts;
    }

    /**
     * Deletes referencing objects before the ones they refer to, going by what the records hold, not the objects. Where
     * records refer to each other in a cycle, the references that break it are emptied first
     *
     * @param array<int, object> $removed By object ID
     *
     * @return list<Write>
     */
    private function planDeletes(array $removed): array
    {
        $references = [];
        foreach ($removed as $id => $object) {
            $managed = $this->managed[$object];

            // The references are needed to find the order, so the object has to be loaded
            if ($this->storage->getAdapter($managed->storeName) instanceof Reader) {
                $this->reflectionClass($managed->storeName)->initializeLazyObject($object);
            }

            if ($managed->stored === null) {
                continue;
            }

            foreach (array_intersect_key($managed->stored->references->counts, $removed) as $target => $count) {
                if ($target === $id) {
                    continue;
                }

                $references[$id][$target] = count(array_keys($managed->stored->nullable, $removed[$target], true)) === $count;
            }
        }

        $clears = [];
        $deletes = [];
        foreach (ReferenceOrder::sort($removed, $references, $this->storage->registry) as [$id, $deferred]) {
            $managed = $this->managed[$removed[$id]];
            $deletes[] = new Write(WriteType::Delete, $removed[$id], $managed);

            $fields = [];
            foreach ($deferred as $target) {
                $fields = [...$fields, ...array_keys($managed->stored->nullable ?? [], $removed[$target], true)];
            }

            if ($fields === []) {
                continue;
            }

            $clears[] = new Write(WriteType::Update, $removed[$id], $managed, clear: $fields);
        }

        return [...$clears, ...array_reverse($deletes)];
    }

    private function hasChanges(object $object, ManagedObject $managed): bool
    {
        [$fields] = $this->encodeFields($object, $managed->storeName, $this->referencesFor($managed));

        return $this->snapshot($managed->storeName, $fields) !== $managed->stored?->fields;
    }

    /** @param array<int, object> $deferred */
    private function referencesFor(ManagedObject $managed, array $deferred = []): References
    {
        return new References(deferred: $deferred, known: $managed->stored->references->targets ?? []);
    }

    /**
     * @param array<int, object> $deferred Referenced objects that are not written yet
     *
     * @return array<string, object> The objects in nullable reference properties, by stored field name
     */
    private function nullableReferences(object $object, string $storeName, array $deferred = []): array
    {
        $codec = $this->codec($storeName);
        $references = [];
        foreach ($this->storage->registry->getMetadata($object::class)->fields as $field) {
            if (
                ! $field->type instanceof Type\NullableType
                || ! $field->type->getWrappedType() instanceof ReferenceType
                || ! $field->property->isInitialized($object)
            ) {
                continue;
            }

            $target = $field->getValue($object);
            if (! is_object($target) || isset($deferred[spl_object_id($target)])) {
                continue;
            }

            $references[$codec->storedFieldName($field->propertyName)] = $target;
        }

        return $references;
    }

    /**
     * Splits the writes into runs that share a transaction
     *
     * @param list<Write> $writes
     *
     * @return list<array{?Transactional, list<Write>}>
     */
    private function groupByTransaction(array $writes): array
    {
        $groups = [];
        $group = [];
        $groupAdapter = null;

        foreach ($writes as $write) {
            $adapter = $this->storage->getAdapter($write->managed->storeName);
            $adapter = $adapter instanceof Transactional ? $adapter : null;

            $joins = $adapter !== null && $adapter->transactionScope() === $groupAdapter?->transactionScope();
            if (! $joins && $group !== []) {
                $groups[] = [$groupAdapter, $group];
                $group = [];
            }

            $group[] = $write;
            $groupAdapter = $adapter;
        }

        if ($group !== []) {
            $groups[] = [$groupAdapter, $group];
        }

        return $groups;
    }

    /**
     * @param list<Write>  $writes
     * @param list<string> $written Receives a description of the writes that cannot be rolled back anymore
     */
    private function runGroup(?Transactional $adapter, array $writes, array &$written): void
    {
        /** @var array<int, StoredState> $states */
        $states = [];
        $descriptions = [];

        $operations = function () use ($writes, &$states, &$descriptions): void {
            // The transaction may be run again, so nothing is kept from an earlier run
            $states = [];
            $descriptions = [];

            foreach ($writes as $write) {
                $this->execute($write, $states);
                $descriptions[] = sprintf(
                    '%s of %s in store "%s"',
                    $write->type->value,
                    json_encode($write->managed->identifier) ?: 'an object',
                    $write->managed->storeName,
                );
            }
        };

        if ($adapter === null) {
            $operations();
        } else {
            $adapter->transactional($operations);
        }

        foreach ($writes as $write) {
            $this->commit($write, $states);
        }

        $written = [...$written, ...$descriptions];
    }

    /** @param array<int, StoredState> $states Of the objects written in this transaction */
    private function execute(Write $write, array &$states): void
    {
        $storeName = $write->managed->storeName;
        $id = spl_object_id($write->object);
        $adapter = $this->writer($storeName);
        $codec = $this->codec($storeName);
        $property = $this->identifierField($storeName)->propertyName;
        $identifierField = $codec->storedFieldName($property);
        $encodedIdentifier = $codec->fieldCodec($property)->encode($write->managed->identifier);

        if ($write->type === WriteType::Delete) {
            $adapter->delete($identifierField, $encodedIdentifier);

            return;
        }

        if ($write->clear !== []) {
            $stored = $states[$id] ?? $write->managed->stored ?? new StoredState();
            $values = [...array_map(unserialize(...), $stored->fields), ...array_fill_keys($write->clear, null)];
            $record = $codec->createRecord([$identifierField => $encodedIdentifier, ...$values]);
            $changes = new Changes(array_fill_keys($write->clear, null), []);
            $adapter->update($identifierField, $encodedIdentifier, $changes, $record);
            $states[$id] = $stored->without($write->clear);

            return;
        }

        $deferred = [];
        foreach ($write->deferred as $target) {
            $deferred[spl_object_id($target)] = $target;
        }

        [$fields, $references] = $this->encodeFields(
            $write->object,
            $storeName,
            $this->referencesFor($write->managed, $deferred),
        );
        $state = new StoredState(
            $this->snapshot($storeName, $fields),
            $references,
            $this->nullableReferences($write->object, $storeName, $deferred),
        );

        unset($fields[$identifierField]);
        $fields = [$identifierField => $encodedIdentifier, ...$fields];

        if ($write->type === WriteType::Insert) {
            $adapter->insert($identifierField, $codec->createRecord($fields));
            $states[$id] = $state;

            return;
        }

        $before = $states[$id] ?? $write->managed->stored;
        $changes = $this->changes($before->fields ?? [], $state->fields, $fields);
        $adapter->update($identifierField, $encodedIdentifier, $changes, $codec->createRecord($fields));
        $states[$id] = $state;
    }

    /** @param array<int, StoredState> $states */
    private function commit(Write $write, array $states): void
    {
        $object = $write->object;
        $managed = $write->managed;
        $id = spl_object_id($object);

        if ($write->type === WriteType::Delete) {
            $this->discard($managed);

            return;
        }

        if ($write->type === WriteType::Insert) {
            $managed->state = ObjectState::Managed;
            unset($this->new[$id]);
        }

        $managed->stored = $states[$id] ?? $managed->stored;
    }

    /**
     * @param array<string, string> $before
     * @param array<string, string> $after
     * @param array<string, mixed>  $fields The encoded values of the object
     */
    private function changes(array $before, array $after, array $fields): Changes
    {
        $set = array_filter(
            array_intersect_key($fields, $after),
            static fn (string $name) => ($before[$name] ?? null) !== $after[$name],
            ARRAY_FILTER_USE_KEY,
        );
        $unset = array_keys(array_filter(
            $before,
            static fn (string $name) => ! isset($after[$name]),
            ARRAY_FILTER_USE_KEY,
        ));

        return new Changes($set, $unset);
    }

    /**
     * @param References $references Notes the references of the object
     *
     * @return array{array<string, mixed>, References}
     */
    private function encodeFields(object $object, string $storeName, References $references): array
    {
        // Loading an object while another one is encoded must not add to the other one's references
        $previous = $this->references;
        $this->references = $references;

        try {
            return [$this->codec($storeName)->encodeFields($object), $references];
        } finally {
            $this->references = $previous;
        }
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, string> The fields except the identifier, serialized so that changes can be detected
     */
    private function snapshot(string $storeName, array $fields): array
    {
        $codec = $this->codec($storeName);
        unset($fields[$codec->storedFieldName($this->identifierField($storeName)->propertyName)]);

        return array_map(serialize(...), $fields);
    }

    private function assertIdentifierUnchanged(object $object, ManagedObject $managed): void
    {
        $field = $this->identifierField($managed->storeName);
        $identifier = $field->property->isInitialized($object) ? $field->getValue($object) : null;
        $key = $identifier === null ? null : $this->key($managed->storeName, $identifier);

        if ($key !== $managed->key) {
            throw new IdentifierChanged($managed->storeName);
        }
    }

    /** Forgets an object that was never written */
    private function forget(object $object, ManagedObject $managed): void
    {
        unset($this->objects[$managed->storeName][$managed->key], $this->unread[$managed->storeName][$managed->key]);
        unset($this->new[spl_object_id($object)], $this->managed[$object]);
    }

    /**
     * Removes an object without a record from the identity map. It stays known, as other objects may still refer to it
     */
    private function discard(ManagedObject $managed): void
    {
        unset($this->objects[$managed->storeName][$managed->key], $this->unread[$managed->storeName][$managed->key]);
        $managed->state = ObjectState::Gone;
    }

    private function reader(string $storeName): Reader
    {
        $adapter = $this->storage->getAdapter($storeName);

        return $adapter instanceof Reader ? $adapter : throw new NotReadable($storeName);
    }

    private function writer(string $storeName): Writer
    {
        $adapter = $this->storage->getAdapter($storeName);

        return $adapter instanceof Writer ? $adapter : throw new NotWritable($storeName);
    }
}
