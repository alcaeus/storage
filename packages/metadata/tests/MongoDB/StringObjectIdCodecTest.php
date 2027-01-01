<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Metadata\MongoDB;

use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Metadata\MongoDB\StringObjectIdCodec;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StringObjectIdCodec::class)]
class StringObjectIdCodecTest extends TestCase
{
    private const string HEX = '0123456789abcdef01234567';

    public function testRoundTrip(): void
    {
        $codec = new StringObjectIdCodec();

        self::assertSame(self::HEX, $codec->encode(new ObjectId(self::HEX)));
        self::assertEquals(new ObjectId(self::HEX), $codec->decode(self::HEX));
    }

    public function testInvalidStringsCannotBeDecoded(): void
    {
        $codec = new StringObjectIdCodec();
        self::assertFalse($codec->canDecode('nope'));

        $this->expectException(UnsupportedValue::class);
        $codec->decode('nope');
    }

    public function testOtherValuesCannotBeEncoded(): void
    {
        $codec = new StringObjectIdCodec();
        self::assertFalse($codec->canEncode(self::HEX));

        $this->expectException(UnsupportedValue::class);
        $codec->encode(self::HEX);
    }
}
