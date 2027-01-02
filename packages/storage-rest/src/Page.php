<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use stdClass;

/** The records of one response */
final readonly class Page
{
    /**
     * @param list<stdClass> $records
     * @param ?Call          $next    The request for the following records, if there are more
     */
    public function __construct(
        public array $records,
        public ?Call $next = null,
    ) {
    }
}
