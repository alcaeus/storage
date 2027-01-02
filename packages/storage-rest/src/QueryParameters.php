<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Storage\Query;

/** The query parameters of a request for the records of a resource. Names and values are those of the service */
final readonly class QueryParameters implements Query
{
    /**
     * @param array<string, mixed> $parameters Booleans are sent as "true" and "false", and null is left out
     * @param int|null             $maxRecords Pages are followed until there are this many records, and no more than these
     *                                         are returned. Not sent to the service
     */
    public function __construct(
        public array $parameters = [],
        public ?int $maxRecords = null,
    ) {
    }
}
