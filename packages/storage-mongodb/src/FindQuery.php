<?php

declare(strict_types=1);

namespace Alcaeus\Storage\MongoDB;

use Alcaeus\Storage\Query;

/** A find on a collection. Field names and values are those of the documents */
final readonly class FindQuery implements Query
{
    /**
     * @param array<string, mixed> $filter  A filter document, which may use operators. Do not build it from input that
     *                                      could add operators of its own
     * @param array<string, mixed> $options Options of the find, such as "sort" or "limit". The type map and the session are
     *                                      set by the adapter
     */
    public function __construct(
        public array $filter = [],
        public array $options = [],
    ) {
    }
}
