<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\MongoDB;

use Alcaeus\Metadata\Codec\MappedObjectCodec;
use Alcaeus\Metadata\FieldMetadata;
use MongoDB\BSON\Document as BSONDocument;
use MongoDB\Codec\DecodeIfSupported;
use MongoDB\Codec\DocumentCodec;
use MongoDB\Codec\EncodeIfSupported;

use function assert;
use function iterator_to_array;

/**
 * Stores a mapped object as a BSON document, with the identifier as "_id"
 *
 * @template T of object
 * @template-extends MappedObjectCodec<T>
 * @template-implements DocumentCodec<T>
 */
final class ObjectCodec extends MappedObjectCodec implements DocumentCodec
{
    /** @use DecodeIfSupported<BSONDocument, T> */
    use DecodeIfSupported;
    /** @use EncodeIfSupported<BSONDocument, T> */
    use EncodeIfSupported;

    public function canDecode(mixed $value): bool
    {
        return $value instanceof BSONDocument;
    }

    public function encode(mixed $value): BSONDocument
    {
        $document = parent::encode($value);
        assert($document instanceof BSONDocument);

        return $document;
    }

    protected function fieldName(FieldMetadata $field): string
    {
        return $field->isIdentifier ? '_id' : $field->fieldName;
    }

    protected function hasField(mixed $record, string $name): bool
    {
        assert($record instanceof BSONDocument);

        return $record->has($name);
    }

    protected function getField(mixed $record, string $name): mixed
    {
        assert($record instanceof BSONDocument);

        return $record->get($name);
    }

    /** @return array<array-key, mixed> */
    protected function getFields(mixed $record): array
    {
        assert($record instanceof BSONDocument);

        return iterator_to_array($record);
    }

    /** @param array<array-key, mixed> $fields */
    public function createRecord(array $fields): BSONDocument
    {
        return BSONDocument::fromPHP($fields);
    }
}
