<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Codec;

use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Metadata\Exception\Reference\NotReferenceable;
use Alcaeus\Metadata\Exception\Store\StoreClassMismatch;
use Alcaeus\Metadata\FieldMetadata;
use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Alcaeus\Metadata\StoreMetadata;
use Alcaeus\Metadata\Type\ReferenceType;

/** Stores a reference as the identifier of the referenced object, in the format of the referencing object */
final readonly class ReferenceCodec implements Codec
{
    public function __construct(
        private ReferenceType $type,
        private Format $format,
        private MetadataRegistry $registry,
        private ReferenceResolver $resolver,
    ) {
    }

    public function canDecode(mixed $value): bool
    {
        return $this->identifierCodec()->canDecode($value);
    }

    public function decode(mixed $value): object
    {
        if (! $this->canDecode($value)) {
            throw UnsupportedValue::invalidDecodableValue($value);
        }

        // The resolver reads from the target store, which may use another format, so it gets the PHP value
        return $this->resolver->getReference(
            $this->targetStore(),
            $this->identifierCodec()->decode($value),
            $this->registry,
        );
    }

    /** @phpstan-assert-if-true object $value */
    public function canEncode(mixed $value): bool
    {
        return $value instanceof $this->type->referencedClass;
    }

    /**
     * Returns the identifier of the object as stored, without loading the object. The resolver provides the identifier,
     * and may return null to leave the reference empty
     */
    public function encode(mixed $value): mixed
    {
        if (! $this->canEncode($value)) {
            throw UnsupportedValue::invalidEncodableValue($value);
        }

        $identifier = $this->resolver->getIdentifier($this->targetStore(), $value, $this->registry);

        return $identifier === null ? null : $this->identifierCodec()->encode($identifier);
    }

    /** @return StoreMetadata<object> */
    private function targetStore(): StoreMetadata
    {
        $store = $this->registry->getStore($this->type->store);
        if ($store->className !== $this->type->referencedClass) {
            throw new StoreClassMismatch($store->name, $this->type->referencedClass, $store->className);
        }

        return $store;
    }

    private function identifier(): FieldMetadata
    {
        return $this->registry->getMetadata($this->type->referencedClass)->identifier
            ?? throw new NotReferenceable($this->type->referencedClass);
    }

    /** Not kept, as building it loads the metadata of the referenced class */
    private function identifierCodec(): Codec
    {
        return $this->format->codecFor($this->identifier()->type, $this->registry, $this->resolver);
    }
}
