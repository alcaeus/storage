<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\DBAL;

use Alcaeus\Metadata\Codec\Codec;

use function assert;
use function is_string;

final class PriceCodec implements Codec
{
    public function canDecode(mixed $value): bool
    {
        return is_string($value);
    }

    public function decode(mixed $value): Price
    {
        assert(is_string($value));

        return new Price((int) $value);
    }

    public function canEncode(mixed $value): bool
    {
        return $value instanceof Price;
    }

    public function encode(mixed $value): string
    {
        assert($value instanceof Price);

        return (string) $value->amount();
    }
}
