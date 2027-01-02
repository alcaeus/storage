<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Alcaeus\Storage\Query;
use SortDirection;

/** The query of the in-memory adapter. All field names and values are as stored */
final readonly class InMemoryQuery implements Query
{
    /**
     * @param array<string, mixed>         $criteria Fields that have to equal a value, which may be null
     * @param array<string, SortDirection> $order    Fields to sort by, the most significant first
     */
    public function __construct(
        public array $criteria = [],
        public array $order = [],
        public ?int $limit = null,
        public int $offset = 0,
    ) {
    }
}
