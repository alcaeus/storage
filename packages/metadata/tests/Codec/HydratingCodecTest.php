<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Metadata\Codec;

use Alcaeus\Metadata\Codec\HydratingCodec;
use Alcaeus\Metadata\Codec\IntCodec;
use Alcaeus\Metadata\Codec\MappedObjectCodec;
use Alcaeus\Metadata\Codec\UnionCodec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Metadata\Exception\Mapping\UnknownProperty;
use Alcaeus\Metadata\Exception\Reference\NotReferenceable;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Metadata\Json\ObjectCodec;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\ReadsIdentifiers;
use Alcaeus\Metadata\StoreMetadata;
use Alcaeus\Tests\Metadata\Fixtures\Author;
use Alcaeus\Tests\Metadata\Fixtures\DocumentWithoutId;
use Alcaeus\Tests\Metadata\Fixtures\IdentityMapReferenceResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

#[CoversClass(MappedObjectCodec::class)]
#[CoversClass(ObjectCodec::class)]
#[CoversClass(UnknownProperty::class)]
#[CoversTrait(ReadsIdentifiers::class)]
class HydratingCodecTest extends TestCase
{
    public function testEncodeFieldsSkipsUninitializedProperties(): void
    {
        $author = new Author();
        $author->name = 'Ada';

        self::assertSame(['name' => 'Ada', 'mentor' => null], $this->createCodec()->encodeFields($author));
    }

    public function testEncodeFieldsLoadsLazyObjects(): void
    {
        $author = (new ReflectionClass(Author::class))->newLazyGhost(static function (Author $author): void {
            $author->id = 1;
            $author->name = 'Grace';
        });

        self::assertSame(['id' => 1, 'name' => 'Grace', 'mentor' => null], $this->createCodec()->encodeFields($author));
    }

    public function testEncodeFieldsRejectsOtherObjects(): void
    {
        $this->expectException(UnsupportedValue::class);
        $this->createCodec()->encodeFields(new stdClass());
    }

    public function testEmbeddedReferencesGoThroughTheResolver(): void
    {
        $resolver = new IdentityMapReferenceResolver([2 => ['id' => 2, 'name' => 'Grace']]);

        $author = $this->createCodec($resolver)->decode(['id' => 1, 'mentor' => 2]);

        self::assertInstanceOf(Author::class, $author);
        self::assertSame('Grace', $author->mentor?->name);
    }

    public function testDecodeIdentifier(): void
    {
        self::assertSame(5, $this->createCodec()->decodeIdentifier(['id' => '5']));
    }

    public function testDecodeIdentifierRejectsOtherValues(): void
    {
        $this->expectException(UnsupportedValue::class);
        $this->createCodec()->decodeIdentifier('5');
    }

    public function testDecodeIdentifierNeedsAnIdentifier(): void
    {
        $registry = new MetadataRegistry();
        $registry->addStore(new StoreMetadata('documents', DocumentWithoutId::class, new JsonFormat()));

        $this->expectException(NotReferenceable::class);
        $registry->getCodec('documents')->decodeIdentifier([]);
    }

    public function testDecodingAClassWithoutIdentifierDoesNotDecodeOne(): void
    {
        $registry = new MetadataRegistry();
        $registry->addStore(new StoreMetadata('documents', DocumentWithoutId::class, new JsonFormat()));

        // decodeIdentifier() throws for this class, so it must not be called
        $document = $registry->getCodec('documents')->decode(['name' => 'Ada']);

        self::assertInstanceOf(DocumentWithoutId::class, $document);
        self::assertSame('Ada', $document->name);
    }

    public function testRecordsCanBeBuiltFromFields(): void
    {
        self::assertEquals((object) ['name' => 'Ada'], $this->createCodec()->createRecord(['name' => 'Ada']));
    }

    public function testFieldsByProperty(): void
    {
        $codec = $this->createCodec();

        self::assertSame('id', $codec->storedFieldName('id'));
        self::assertInstanceOf(IntCodec::class, $codec->fieldCodec('id'));
        self::assertNotInstanceOf(UnionCodec::class, $codec->fieldCodec('name'));
    }

    public function testUnknownPropertiesAreRejected(): void
    {
        $this->expectException(UnknownProperty::class);
        $this->createCodec()->storedFieldName('unknown');
    }

    private function createCodec(?IdentityMapReferenceResolver $resolver = null): HydratingCodec
    {
        $registry = new MetadataRegistry();
        $registry->addStore(new StoreMetadata('authors', Author::class, new JsonFormat()));

        return $registry->getCodec('authors', $resolver ?? new IdentityMapReferenceResolver());
    }
}
