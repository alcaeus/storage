<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\DBAL;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Storage\DBAL\ColumnFormat;
use Alcaeus\Storage\DBAL\DbalStorage;
use Alcaeus\Storage\DBAL\JsonColumnCodec;
use Alcaeus\Storage\DBAL\JsonValue;
use Alcaeus\Storage\DBAL\RowCodec;
use Alcaeus\Storage\DBAL\SqlDateTimeCodec;
use Alcaeus\Storage\DBAL\SqlFormat;
use Alcaeus\Storage\DBAL\ViewAdapter;
use Alcaeus\Storage\Exception\NotWritable;
use Alcaeus\Storage\Storage;
use Alcaeus\Storage\Test\Model\Source;
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\Uid\Uuid;

#[CoversClass(DbalStorage::class)]
#[CoversClass(SqlFormat::class)]
#[CoversClass(ColumnFormat::class)]
#[CoversClass(RowCodec::class)]
#[CoversClass(JsonColumnCodec::class)]
#[CoversClass(JsonValue::class)]
#[CoversClass(SqlDateTimeCodec::class)]
#[CoversClass(ViewAdapter::class)]
class SqlFormatTest extends TestCase
{
    private DbalStorage $dbal;
    private Storage $storage;

    protected function setUp(): void
    {
        $schema = new Schema();
        $table = $schema->createTable('records');
        $table->addColumn('id', 'string', ['length' => 36]);
        $table->addColumn('when', 'datetime', ['notnull' => false]);
        $table->addColumn('plain', 'json', ['notnull' => false]);
        $table->addColumn('price', 'string', ['length' => 20, 'notnull' => false]);
        $table->setPrimaryKey(['id']);

        $connection = Database::connect();
        Database::create($connection, $schema);

        $this->dbal = new DbalStorage($connection);
        $this->dbal->format()->register(Price::class, new PriceCodec());
        $this->storage = new Storage();
        $this->storage->addStore('records', Record::class, $this->dbal->table('records'));
    }

    public function testDatesAreStoredInUtc(): void
    {
        $record = new Record(Uuid::v7());
        $record->when = new DateTime('2026-03-04T05:06:07+02:00');
        $record->plain = (object) ['a' => 1];
        $record->price = new Price(5);

        $manager = $this->storage->createObjectManager();
        $manager->persist('records', $record);
        $manager->flush();

        $stored = $this->storage->createObjectManager()->find('records', $record->id);
        self::assertInstanceOf(Record::class, $stored);
        self::assertSame('2026-03-04 03:06:07 +00:00', $stored->when?->format('Y-m-d H:i:s P'));
        self::assertEquals((object) ['a' => 1], $stored->plain);
        self::assertEquals(new Price(5), $stored->price);
    }

    public function testRowsKeepTheFieldsTheirClassDoesNotMap(): void
    {
        $codec = $this->codec(Type::object(Record::class));
        $id = (string) Uuid::v7();

        $row = $codec->encode($codec->decode(['id' => $id, 'extra' => 1]));

        self::assertIsArray($row);
        self::assertSame(1, $row['extra']);
    }

    public function testViewsAreOnlyRead(): void
    {
        $this->storage->addStore('view', Record::class, $this->dbal->view('records'));

        $this->expectException(NotWritable::class);
        $this->storage->createObjectManager()->persist('view', new Record(Uuid::v7()));
    }

    #[RequiresPhpExtension('mongodb')]
    public function testObjectIdsAreStrings(): void
    {
        $codec = $this->codec(Type::object(ObjectId::class));

        self::assertSame('0123456789abcdef01234567', $codec->encode(new ObjectId('0123456789abcdef01234567')));
    }

    public function testListsAndMapsAreJson(): void
    {
        $codec = $this->codec(Type::nullable(Type::list(Type::object(DateTimeImmutable::class))));

        $json = $codec->encode([new DateTimeImmutable('2026-03-04T05:06:07+02:00')]);
        self::assertEquals(new JsonValue('["2026-03-04T05:06:07.000000+02:00"]'), $json);
        self::assertTrue($codec->canDecode($json));
        self::assertNull($codec->encode(null));

        $this->expectException(UnsupportedValue::class);
        $codec->decode(5);
    }

    public function testTablesShareTheFormat(): void
    {
        self::assertSame($this->dbal->format(), $this->dbal->table('records')->format());
    }

    public function testEmbeddedObjectsAreJson(): void
    {
        $codec = $this->codec(Type::nullable(Type::object(Source::class)));

        self::assertTrue($codec->canEncode(new Source('Notes', 1843)));
        self::assertEquals(new JsonValue('{"title":"Notes","year":1843}'), $codec->encode(new Source('Notes', 1843)));
    }

    public function testInvalidDates(): void
    {
        $codec = $this->codec(Type::object(DateTimeImmutable::class));
        self::assertFalse($codec->canDecode('tomorrow'));

        $this->expectException(UnsupportedValue::class);
        $codec->decode('tomorrow');
    }

    public function testOtherValuesAreNoDates(): void
    {
        $this->expectException(UnsupportedValue::class);
        $this->codec(Type::object(DateTimeImmutable::class))->encode('2026-03-04 05:06:07');
    }

    /** @param Type<mixed> $type */
    private function codec(Type $type): Codec
    {
        return $this->dbal->format()->codecFor($type, $this->storage->registry, $this->storage->createObjectManager());
    }
}
