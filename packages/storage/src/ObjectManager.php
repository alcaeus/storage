<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Alcaeus\Metadata\Codec\HydratingCodec;
use Alcaeus\Metadata\FieldMetadata;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\ReadsIdentifiers;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Alcaeus\Metadata\StoreMetadata;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Exception\NotReadable;
use Alcaeus\Storage\Exception\ObjectNotFound;
use Alcaeus\Storage\Exception\StoreMismatch;
use Alcaeus\Storage\Exception\UnmanageableClass;
use ReflectionClass;
use Throwable;
use WeakMap;

use function assert;
use function serialize;

/**
 * Reads objects and keeps track of their identity: there is one object per store and identifier. It holds on to every
 * object it has seen, so it is meant to be short-lived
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

    /** @var array<string, HydratingCodec> */
    private array $codecs = [];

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

        try {
            $class->initializeLazyObject($object);
        } catch (Throwable $exception) {
            // Nothing is known about an object that could not be hydrated
            if ($isNew) {
                unset($this->objects[$storeName][$key], $this->managed[$object]);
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
            return $this->readIdentifier($store, $object, $registry);
        }

        if ($managed->storeName !== $store->name) {
            throw new StoreMismatch($store->name, $managed->storeName);
        }

        return $managed->identifier;
    }

    /** Creates an object that is only loaded once something other than its identifier is accessed */

    /**
     * The reflection that the metadata of a store's class holds
     *
     * @return ReflectionClass<object>
     */
    private function reflectionClass(string $storeName): ReflectionClass
    {
        return $this->storage->registry->getMetadata($this->storage->registry->getStore($storeName)->className)->class;
    }

    private function createReference(string $storeName, mixed $identifier, string $key): object
    {
        $metadata = $this->storage->registry->getMetadata($this->storage->registry->getStore($storeName)->className);
        $managed = new ManagedObject($storeName, $identifier, $key);

        $object = $metadata->class->newLazyGhost(fn (object $object) => $this->load($object, $managed));
        $this->identifierField($storeName)->setValue($object, $identifier);

        $this->managed[$object] = $managed;
        $this->objects[$storeName][$key] = $object;

        return $object;
    }

    private function load(object $object, ManagedObject $managed): void
    {
        $record = $managed->record
            ?? $this->read($managed->storeName, $managed->identifier)
            ?? throw new ObjectNotFound($managed->storeName, $managed->identifier);

        $this->codec($managed->storeName)->hydrate($object, $record);
    }

    private function read(string $storeName, mixed $identifier): mixed
    {
        $adapter = $this->storage->getAdapter($storeName);
        if (! $adapter instanceof Reader) {
            throw new NotReadable($storeName);
        }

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
}
