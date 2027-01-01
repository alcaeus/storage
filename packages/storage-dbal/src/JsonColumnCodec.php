<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;

use function is_string;
use function json_decode;
use function json_encode;
use function json_validate;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;

/** Stores a value in a JSON column */
final readonly class JsonColumnCodec implements Codec
{
    /** @param Codec $codec Converts between the value and what json_encode() and json_decode() work with */
    public function __construct(private Codec $codec)
    {
    }

    public function canDecode(mixed $value): bool
    {
        $json = $value instanceof JsonValue ? $value->json : $value;

        return is_string($json) && json_validate($json) && $this->codec->canDecode(json_decode($json));
    }

    public function decode(mixed $value): mixed
    {
        $json = $value instanceof JsonValue ? $value->json : $value;
        if (! is_string($json)) {
            throw UnsupportedValue::invalidDecodableValue($value);
        }

        return $this->codec->decode(json_decode($json, flags: JSON_THROW_ON_ERROR));
    }

    public function canEncode(mixed $value): bool
    {
        return $this->codec->canEncode($value);
    }

    public function encode(mixed $value): JsonValue
    {
        return new JsonValue(json_encode($this->codec->encode($value), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }
}
