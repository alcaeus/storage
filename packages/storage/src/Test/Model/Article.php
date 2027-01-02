<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Test\Model;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;
use DateTimeImmutable;

/** Has a field of every kind that adapters have to store */
#[MappedObject]
class Article
{
    #[Field]
    public int $views = 0;

    #[Field]
    public float $rating = 0.0;

    #[Field]
    public bool $published = false;

    #[Field]
    public ?string $summary = null;

    #[Field]
    public ?DateTimeImmutable $publishedAt = null;

    #[Field]
    public ?Source $source = null;

    /** @var list<string> */
    #[Field]
    public array $tags = [];

    /** @var array<string, int> */
    #[Field]
    public array $counters = [];

    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field]
        public string $title,
        #[Reference(store: 'authors')]
        public Author $author,
    ) {
    }
}
