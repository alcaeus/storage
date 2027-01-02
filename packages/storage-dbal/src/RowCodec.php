<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Codec\MappedObjectCodec;
use stdClass;

use function array_key_exists;
use function assert;
use function is_array;

/**
 * Stores a mapped object as a row
 *
 * @internal
 *
 * @template T of object
 * @template-extends MappedObjectCodec<T>
 */
final class RowCodec extends MappedObjectCodec
{
    public function canDecode(mixed $value): bool
    {
        return is_array($value) || $value instanceof stdClass;
    }

    protected function hasField(mixed $record, string $name): bool
    {
        assert(is_array($record) || $record instanceof stdClass);

        return array_key_exists($name, (array) $record);
    }

    protected function getField(mixed $record, string $name): mixed
    {
        assert(is_array($record) || $record instanceof stdClass);

        return ((array) $record)[$name] ?? null;
    }

    /** @return array<array-key, mixed> */
    protected function getFields(mixed $record): array
    {
        assert(is_array($record) || $record instanceof stdClass);

        return (array) $record;
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed>
     */
    public function createRecord(array $fields): array
    {
        return $fields;
    }
}
