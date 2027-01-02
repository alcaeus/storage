<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;

interface Reader extends StorageAdapter
{
    /** @return mixed The record with the identifier, or null if there is none */
    public function find(string $identifierField, mixed $identifier): mixed;

    /**
     * @return iterable<mixed> The records matching the query
     *
     * @throws UnsupportedQuery if the location cannot express a part of the query. It is never filtered in memory.
     */
    public function findBy(Query $query): iterable;
}
