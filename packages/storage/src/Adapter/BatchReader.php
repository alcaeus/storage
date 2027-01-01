<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

/** A reader that can read several records at once, which the manager uses to load references */
interface BatchReader extends Reader
{
    /**
     * @param non-empty-list<mixed> $identifiers
     *
     * @return iterable<mixed> The records with these identifiers, in any order. Missing ones are left out
     */
    public function findMany(string $identifierField, array $identifiers): iterable;
}
