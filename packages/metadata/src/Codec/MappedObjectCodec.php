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
use WeakMap;

use function array_diff_key;

/**
 * Converts between mapped objects and records. The format decides what a record is
 *
 * @template T of object
 */
abstract class MappedObjectCodec implements HydratingCodec
{
    /** @var array<string, Codec> */
    private array $fieldCodecs = [];

    /**
     * The fields of embedded records that the class does not map, by the object that was decoded from the record and the
     * class of the codec, which stands for what a record is. Shared by all codecs, so that an object keeps its fields
     * when it moves to another property
     *
     * @var WeakMap<object, array<class-string, array<array-key, mixed>>>|null
     */
    private static ?WeakMap $unmappedFields = null;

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

    /** @return array<array-key, mixed> All fields of the record, by name */
    abstract protected function getFields(mixed $record): array;

    /**
     * The name under which a record holds a field. This is the mapped name, unless a format has its own name for a
     * field, as MongoDB does for the identifier
     */
    protected function fieldName(FieldMetadata $field): string
    {
        return $field->fieldName;
    }

    /** @phpstan-assert-if-true T $value */
    public function canEncode(mixed $value): bool
    {
        return $value instanceof $this->metadata->className;
    }

    /**
     * Fields that the class does not map stay with the object, and are written again when it is encoded
     *
     * @return T A lazy object that only has its identifier until something else is accessed
     */
    public function decode(mixed $value): object
    {
        if (! $this->canDecode($value)) {
            throw UnsupportedValue::invalidDecodableValue($value);
        }

        $object = $this->metadata->class->newLazyGhost(
            function (object $object) use ($value): void {
                $this->hydrate($object, $value);
                $this->keepUnmappedFields($object, $value);
            },
        );

        $this->metadata->identifier?->setValue($object, $this->decodeIdentifier($value));

        // Without any other property, the object is not lazy
        if (! $this->metadata->class->isUninitializedLazyObject($object)) {
            $this->keepUnmappedFields($object, $value);
        }

        return $object;
    }

    public function encode(mixed $value): mixed
    {
        if (! $this->canEncode($value)) {
            throw UnsupportedValue::invalidEncodableValue($value);
        }

        // Records may lack fields, such as ones written before a property was added, which leaves the property unset
        $fields = $this->encodeFields($value);

        return $this->createRecord($fields + (self::$unmappedFields[$value][static::class] ?? []));
    }

    public function decodeIdentifier(mixed $record): mixed
    {
        if (! $this->canDecode($record)) {
            throw UnsupportedValue::invalidDecodableValue($record);
        }

        $identifier = $this->metadata->identifier ?? throw new NotReferenceable($this->metadata->className);

        return $this->codecForField($identifier)->decode($this->getField($record, $this->fieldName($identifier)));
    }

    /** @return array<string, mixed> */
    public function encodeFields(object $object): array
    {
        if (! $this->canEncode($object)) {
            throw UnsupportedValue::invalidEncodableValue($object);
        }

        // An uninitialized lazy object has no values yet
        $instance = $this->metadata->class->initializeLazyObject($object);

        $fields = [];
        foreach ($this->metadata->fields as $field) {
            if (! $field->property->isInitialized($instance)) {
                continue;
            }

            $fields[$this->fieldName($field)] = $this->codecForField($field)->encode($field->getValue($instance));
        }

        return $fields;
    }

    public function storedFieldName(string $propertyName): string
    {
        return $this->fieldName($this->field($propertyName));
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

            $name = $this->fieldName($field);
            if (! $this->hasField($data, $name)) {
                continue;
            }

            $this->decodeField($field, $object, $this->getField($data, $name));
        }
    }

    private function keepUnmappedFields(object $object, mixed $record): void
    {
        $mapped = [];
        foreach ($this->metadata->fields as $field) {
            $mapped[$this->fieldName($field)] = true;
        }

        $unmapped = array_diff_key($this->getFields($record), $mapped);
        if ($unmapped === []) {
            return;
        }

        self::$unmappedFields ??= new WeakMap();
        self::$unmappedFields[$object] = [...self::$unmappedFields[$object] ?? [], static::class => $unmapped];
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

    /** Built on first use, so that classes can embed themselves or each other */
    private function codecForField(FieldMetadata $field): Codec
    {
        return $this->fieldCodecs[$field->propertyName]
            ??= $this->format->codecFor($field->type, $this->registry, $this->resolver);
    }
}
