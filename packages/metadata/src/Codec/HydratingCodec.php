<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Codec;

use Alcaeus\Metadata\Exception\Mapping\UnknownProperty;

/** A codec for mapped objects, which can also fill an existing object, such as a lazy one, and work with single fields */
interface HydratingCodec extends Codec
{
    /**
     * Sets all fields except the identifier, which lazy objects already have
     *
     * @param mixed $data The stored record
     */
    public function hydrate(object $object, mixed $data): void;

    /**
     * Returns the identifier of a record as the PHP value of the identifier property
     *
     * @param mixed $record The stored record
     */
    public function decodeIdentifier(mixed $record): mixed;

    /**
     * Encodes the fields of an object. Unlike encode(), this leaves out properties that are not initialized, such as one
     * that the stored record did not have
     *
     * @return array<string, mixed> The encoded values, indexed by their name in the record
     */
    public function encodeFields(object $object): array;

    /**
     * @param array<array-key, mixed> $fields The encoded values, indexed by their name in the record
     *
     * @return mixed A record holding the fields
     */
    public function createRecord(array $fields): mixed;

    /**
     * The name of the field in the record that holds a property
     *
     * @throws UnknownProperty
     */
    public function storedFieldName(string $propertyName): string;

    /**
     * The codec for the value of a property
     *
     * @throws UnknownProperty
     */
    public function fieldCodec(string $propertyName): Codec;
}
