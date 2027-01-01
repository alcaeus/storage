<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/** What to read from a location. All field names and values are as stored */
final readonly class Query
{
    /**
     * @param array<string, mixed>     $criteria Fields that have to equal a value, which may be null
     * @param array<string, Direction> $order    Fields to sort by, the most significant first
     */
    public function __construct(
        public array $criteria = [],
        public array $order = [],
        public ?int $limit = null,
        public int $offset = 0,
    ) {
    }
}
