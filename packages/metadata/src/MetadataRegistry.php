<?php

declare(strict_types=1);

namespace Alcaeus\Metadata;

use Alcaeus\Graph\Graph;
use Alcaeus\Metadata\Codec\HydratingCodec;
use Alcaeus\Metadata\Exception\Loader\UnmappedClass;
use Alcaeus\Metadata\Exception\Store\DuplicateStore;
use Alcaeus\Metadata\Exception\Store\UnknownStore;
use Alcaeus\Metadata\Loader\AttributeLoader;
use Alcaeus\Metadata\Loader\Loader;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Alcaeus\Metadata\Reference\UnresolvableReferenceResolver;
use ReflectionClass;
use Symfony\Component\TypeInfo\Type;

use function array_values;
use function class_exists;

final class MetadataRegistry
{
    /** @var Graph<ObjectMetadata<object>, FieldMetadata> $graph */
    private readonly Graph $graph;

    /** @var array<string, StoreMetadata<object>> */
    private array $stores = [];

    public function __construct(private readonly Loader $loader = new AttributeLoader())
    {
        $this->graph = new Graph();
    }

    /** @param StoreMetadata<object> $store */
    public function addStore(StoreMetadata $store): void
    {
        if (isset($this->stores[$store->name])) {
            throw new DuplicateStore($store->name);
        }

        $this->stores[$store->name] = $store;
    }

    /** @return StoreMetadata<object> */
    public function getStore(string $name): StoreMetadata
    {
        return $this->stores[$name] ?? throw new UnknownStore($name);
    }

    /**
     * Returns the codec for the objects of a store
     *
     * @param ReferenceResolver $resolver Provides the objects and identifiers for references. By default, referenced
     *                                    objects only know their identifier
     */
    public function getCodec(
        string $storeName,
        ReferenceResolver $resolver = new UnresolvableReferenceResolver(),
    ): HydratingCodec {
        $store = $this->getStore($storeName);
        $codec = $store->format->codecFor(Type::object($store->className), $this, $resolver);

        // A format may have a codec of its own registered for the class
        return $codec instanceof HydratingCodec ? $codec : throw new UnmappedClass($store->className);
    }

    /**
     * @param class-string<T> $className
     *
     * @return ObjectMetadata<T>
     *
     * @template T of object
     */
    public function getMetadata(string $className): ObjectMetadata
    {
        if ($this->graph->hasNode($className)) {
            return $this->getLoadedMetadata($className);
        }

        return $this->loadMetadata($className);
    }

    /**
     * @param class-string<T> $className
     *
     * @return ObjectMetadata<T>|null
     *
     * @template T of object
     */
    public function tryGetMetadata(string $className): ?ObjectMetadata
    {
        if ($this->graph->hasNode($className)) {
            return $this->getLoadedMetadata($className);
        }

        try {
            return $this->loadMetadata($className);
        } catch (UnmappedClass) {
            return null;
        }
    }

    /**
     * The mapped classes that the fields of a class refer to or embed
     *
     * @param class-string $className
     *
     * @return list<class-string>
     */
    public function getLinkedClassNames(string $className): array
    {
        // The node is connected once its metadata is loaded
        new ReflectionClass(ObjectMetadata::class)->initializeLazyObject($this->getMetadata($className));

        $classNames = [];
        foreach ($this->graph->getOutgoingEdges($this->graph->getNode($className)) as $edge) {
            /** @var class-string $linkedClass */
            $linkedClass = $edge->to->id;
            $classNames[$linkedClass] = $linkedClass;
        }

        return array_values($classNames);
    }

    public function hasMetadata(string $className): bool
    {
        return $this->graph->hasNode($className);
    }

    /**
     * The returned metadata is a lazy object: it is only loaded once something other than the class is accessed. This
     * allows classes to link to themselves or to each other
     *
     * @param class-string<T> $className
     *
     * @return ObjectMetadata<T>
     *
     * @throws UnmappedClass
     *
     * @template T of object
     */
    public function loadMetadata(string $className): ObjectMetadata
    {
        if (! $this->loader->isMapped($className)) {
            throw new UnmappedClass($className);
        }

        $reflector = new ReflectionClass(ObjectMetadata::class);

        /** @var ObjectMetadata<T> $metadata */
        $metadata = $reflector->newLazyProxy(function () use ($className): ObjectMetadata {
            $metadata = $this->loader->load($className, $this);
            $this->connectLinkedClasses($metadata);

            return $metadata;
        });

        // Setting the class up front means that reading the class name does not load the metadata
        $reflector->getProperty('class')->setRawValueWithoutLazyInitialization($metadata, new ReflectionClass($className));

        $this->graph->addNode($className, $metadata);

        return $metadata;
    }

    /** @param ObjectMetadata<object> $metadata */
    private function connectLinkedClasses(ObjectMetadata $metadata): void
    {
        foreach ($metadata->fields as $field) {
            foreach ($this->getLinkedClasses($field->type) as $linkedClass) {
                // Ensures the node exists for loaders that don't get linked metadata from this store
                $this->getMetadata($linkedClass);
                $this->graph->connect($metadata->className, $linkedClass, $field);
            }
        }
    }

    /**
     * @param Type<mixed> $type
     *
     * @return iterable<class-string>
     */
    private function getLinkedClasses(Type $type): iterable
    {
        $types = match (true) {
            $type instanceof Type\NullableType => [$type->getWrappedType()],
            $type instanceof Type\UnionType => $type->getTypes(),
            $type instanceof Type\CollectionType => [$type->getCollectionValueType()],
            default => [],
        };

        foreach ($types as $innerType) {
            foreach ($this->getLinkedClasses($innerType) as $linkedClass) {
                yield $linkedClass;
            }
        }

        if (! $type instanceof Type\ObjectType) {
            return;
        }

        /** @var class-string $className */
        $className = $type->getClassName();
        if (! class_exists($className) || ! $this->loader->isMapped($className)) {
            return;
        }

        yield $className;
    }

    /**
     * @param class-string<T> $className
     *
     * @return ObjectMetadata<T>
     *
     * @template T of object
     */
    private function getLoadedMetadata(string $className): ObjectMetadata
    {
        // The graph holds metadata for many classes, but a node is always stored under its own class name
        /** @var ObjectMetadata<T> $metadata */
        $metadata = $this->graph->getNode($className)->data;

        return $metadata;
    }
}
