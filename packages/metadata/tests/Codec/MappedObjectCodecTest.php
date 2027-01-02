<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Metadata\Codec;

use Alcaeus\Metadata\Codec\MappedObjectCodec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\UnresolvableReferenceResolver;
use Alcaeus\Tests\Metadata\Fixtures\NullableIdentifier;
use Alcaeus\Tests\Metadata\Fixtures\TestDocumentA;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function array_key_exists;
use function assert;
use function get_object_vars;
use function is_array;

/** Tests what a format gets from the base class, with plain arrays as records */
#[CoversClass(MappedObjectCodec::class)]
#[CoversClass(UnsupportedValue::class)]
class MappedObjectCodecTest extends TestCase
{
    public function testRecordsUseTheMappedFieldNames(): void
    {
        $codec = $this->createCodec();
        $record = ['id' => 1, 'notes' => 'Hi', 'fullName' => 'Ada'];

        $object = $codec->decode($record);

        self::assertInstanceOf(TestDocumentA::class, $object);
        self::assertSame('Ada', $object->name);
        self::assertEquals($record, $codec->encode($object));
    }

    public function testPropertiesThatAreNotSetAreLeftOut(): void
    {
        $codec = $this->createCodec();

        // The name is missing, while the notes have a default
        self::assertSame(['notes' => '', 'id' => 1], $codec->encode($codec->decode(['id' => 1])));
    }

    public function testFieldsThatAreNotMappedStayWithTheObject(): void
    {
        $codec = $this->createCodec();
        $record = ['id' => 1, 'notes' => 'Hi', 'fullName' => 'Ada', 'isbn' => '123', 7 => 'x'];

        $object = $codec->decode($record);
        $object->notes = 'Changed';

        self::assertEquals(['notes' => 'Changed'] + $record, $this->createCodec()->encode($object));
        self::assertArrayNotHasKey('isbn', $codec->encode(new TestDocumentA(1, 'Ada')));
    }

    public function testFieldsStayWithAnObjectThatIsNotLazy(): void
    {
        $codec = $this->createCodec(NullableIdentifier::class);
        $record = ['id' => 1, 'isbn' => '123'];

        self::assertEquals($record, $codec->encode($codec->decode($record)));
    }

    public function testInvalidRecordsCannotBeDecoded(): void
    {
        $this->expectException(UnsupportedValue::class);
        $this->createCodec()->decode('not a record');
    }

    public function testOtherValuesCannotBeEncoded(): void
    {
        $this->expectException(UnsupportedValue::class);
        $this->createCodec()->encode('not an object');
    }

    /**
     * @param class-string<T> $className
     *
     * @return MappedObjectCodec<T>
     *
     * @template T of object
     */
    private function createCodec(string $className = TestDocumentA::class): MappedObjectCodec
    {
        $registry = new MetadataRegistry();

        $metadata = $registry->getMetadata($className);
        $resolver = new UnresolvableReferenceResolver();

        return new class ($metadata, new JsonFormat(), $registry, $resolver) extends MappedObjectCodec {
            public function canDecode(mixed $value): bool
            {
                return is_array($value);
            }

            protected function hasField(mixed $record, string $name): bool
            {
                assert(is_array($record));

                return array_key_exists($name, $record);
            }

            protected function getField(mixed $record, string $name): mixed
            {
                assert(is_array($record));

                return $record[$name];
            }

            /** @return array<array-key, mixed> */
            protected function getFields(mixed $record): array
            {
                assert(is_array($record));

                return get_object_vars((object) $record);
            }

            /**
             * @param array<array-key, mixed> $fields
             *
             * @return array<string, mixed>
             */
            public function createRecord(array $fields): array
            {
                return $fields;
            }
        };
    }
}
