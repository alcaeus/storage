<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\MongoDB;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use MongoDB\BSON\ObjectId;

use function is_string;
use function preg_match;

/** Stores an ObjectId as its hexadecimal string, for formats other than BSON */
final readonly class StringObjectIdCodec implements Codec
{
    /** @phpstan-assert-if-true string $value */
    public function canDecode(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{24}$/iD', $value) === 1;
    }

    /** @phpstan-assert-if-true ObjectId $value */
    public function canEncode(mixed $value): bool
    {
        return $value instanceof ObjectId;
    }

    public function decode(mixed $value): ObjectId
    {
        if (! $this->canDecode($value)) {
            throw UnsupportedValue::invalidDecodableValue($value);
        }

        return new ObjectId($value);
    }

    public function encode(mixed $value): string
    {
        if (! $this->canEncode($value)) {
            throw UnsupportedValue::invalidEncodableValue($value);
        }

        return (string) $value;
    }
}
