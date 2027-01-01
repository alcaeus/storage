<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Metadata\Reference;

use Alcaeus\Metadata\Exception\Reference\MissingIdentifier;
use Alcaeus\Metadata\Exception\Reference\NotReferenceable;
use Alcaeus\Metadata\Exception\Reference\ReferenceNotResolvable;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\ReadsIdentifiers;
use Alcaeus\Metadata\Reference\UnresolvableReferenceResolver;
use Alcaeus\Metadata\StoreMetadata;
use Alcaeus\Tests\Metadata\Fixtures\Author;
use Alcaeus\Tests\Metadata\Fixtures\DocumentWithoutId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnresolvableReferenceResolver::class)]
#[CoversClass(ReferenceNotResolvable::class)]
#[CoversTrait(ReadsIdentifiers::class)]
class UnresolvableReferenceResolverTest extends TestCase
{
    public function testOnlyTheIdentifierCanBeAccessed(): void
    {
        $store = new StoreMetadata('authors', Author::class, new JsonFormat());
        $author = (new UnresolvableReferenceResolver())->getReference($store, 5, new MetadataRegistry());

        self::assertSame(5, $author->id);

        $this->expectException(ReferenceNotResolvable::class);
        $author->name;
    }

    public function testReadsTheIdentifierProperty(): void
    {
        $store = new StoreMetadata('authors', Author::class, new JsonFormat());
        $author = new Author();
        $author->id = 5;

        self::assertSame(5, (new UnresolvableReferenceResolver())->getIdentifier($store, $author, new MetadataRegistry()));
    }

    public function testFailsWithoutAnIdentifier(): void
    {
        $store = new StoreMetadata('authors', Author::class, new JsonFormat());

        $this->expectException(MissingIdentifier::class);
        (new UnresolvableReferenceResolver())->getIdentifier($store, new Author(), new MetadataRegistry());
    }

    public function testFailsForAClassWithoutAnIdentifierProperty(): void
    {
        $store = new StoreMetadata('documents', DocumentWithoutId::class, new JsonFormat());

        $this->expectException(NotReferenceable::class);
        (new UnresolvableReferenceResolver())->getIdentifier($store, new DocumentWithoutId(), new MetadataRegistry());
    }
}
