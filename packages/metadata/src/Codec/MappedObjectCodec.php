<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Codec;

use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Metadata\Exception\Mapping\UnknownProperty;
use Alcaeus\Metadata\Exception\Reference\NotReferenceable;
use Alcaeus\Metadata\FieldMetadata;
use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\ObjectMetadata;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use ReflectionClass;

/**
 * Converts between mapped objects and records. The format decides what a record is
 *
 * @template T of object
 */
abstract class MappedObjectCodec implements HydratingCodec
{
    /** @var array<string, Codec> */
    private array $fieldCodecs = [];

    /** @param ObjectMetadata<T> $metadata */
    public function __construct(
        private readonly ObjectMetadata $metadata,
        private readonly Format $format,
        private readonly MetadataRegistry $registry,
        private readonly ReferenceResolver $resolver,
    ) {
    }

    abstract protected function hasField(mixed $record, string $name): bool;

    abstract protected function getField(mixed $record, string $name): mixed;

    /** The name of the field in the record, which a format may change */
    protected function fieldName(FieldMetadata $field, bool $isIdentifier): string
    {
        return $field->fieldName;
    }

    /** @phpstan-assert-if-true T $value */
    public function canEncode(mixed $value): bool
    {
        return $value instanceof $this->metadata->className;
    }

    /** @return T A lazy object that only has its identifier until something else is accessed */
    public function decode(mixed $value): object
    {
        if (! $this->canDecode($value)) {
            throw UnsupportedValue::invalidDecodableValue($value);
        }

        $object = $this->metadata->class->newLazyGhost(
            function (object $object) use ($value): void {
                $this->hydrate($object, $value);
            },
        );

        $this->metadata->identifier?->setValue($object, $this->decodeIdentifier($value));

        return $object;
    }

    public function encode(mixed $value): mixed
    {
        if (! $this->canEncode($value)) {
            throw UnsupportedValue::invalidEncodableValue($value);
        }

        $fields = [];
        foreach ($this->metadata->fields as $field) {
            $fields[$this->recordName($field)] = $this->codecForField($field)->encode($field->getValue($value));
        }

        return $this->createRecord($fields);
    }

    public function decodeIdentifier(mixed $record): mixed
    {
        if (! $this->canDecode($record)) {
            throw UnsupportedValue::invalidDecodableValue($record);
        }

        $identifier = $this->metadata->identifier ?? throw new NotReferenceable($this->metadata->className);

        return $this->codecForField($identifier)->decode($this->getField($record, $this->recordName($identifier)));
    }

    /** @return array<string, mixed> */
    public function encodeFields(object $object): array
    {
        if (! $this->canEncode($object)) {
            throw UnsupportedValue::invalidEncodableValue($object);
        }

        // An uninitialized lazy object has no values yet
        $instance = new ReflectionClass($object)->initializeLazyObject($object);

        $fields = [];
        foreach ($this->metadata->fields as $field) {
            if (! $field->property->isInitialized($instance)) {
                continue;
            }

            $fields[$this->recordName($field)] = $this->codecForField($field)->encode($field->getValue($instance));
        }

        return $fields;
    }

    public function storedFieldName(string $propertyName): string
    {
        return $this->recordName($this->field($propertyName));
    }

    public function fieldCodec(string $propertyName): Codec
    {
        return $this->codecForField($this->field($propertyName));
    }

    public function hydrate(object $object, mixed $data): void
    {
        foreach ($this->metadata->fields as $field) {
            if ($field === $this->metadata->identifier) {
                continue;
            }

            $name = $this->recordName($field);
            if (! $this->hasField($data, $name)) {
                continue;
            }

            $this->decodeField($field, $object, $this->getField($data, $name));
        }
    }

    private function decodeField(FieldMetadata $field, object $object, mixed $value): void
    {
        $field->setValue($object, $this->codecForField($field)->decode($value));
    }

    private function field(string $propertyName): FieldMetadata
    {
        return $this->metadata->fields[$propertyName]
            ?? throw new UnknownProperty($this->metadata->className, $propertyName);
    }

    private function recordName(FieldMetadata $field): string
    {
        return $this->fieldName($field, $field === $this->metadata->identifier);
    }

    /** Built on first use, so that classes can embed themselves or each other */
    private function codecForField(FieldMetadata $field): Codec
    {
        return $this->fieldCodecs[$field->propertyName]
            ??= $this->format->codecFor($field->type, $this->registry, $this->resolver);
    }
}
