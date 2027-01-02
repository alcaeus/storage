<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Storage\Query;
use Closure;
use Doctrine\DBAL\Query\QueryBuilder;

/** A select on a table or view */
final readonly class SelectQuery implements Query
{
    /**
     * @param Closure(QueryBuilder): mixed $configure Adds to a query builder that selects all columns of the location, such
     *                                                as conditions, an order or a limit. Column names are not quoted
     *                                                for you, and values belong in parameters
     */
    public function __construct(public Closure $configure)
    {
    }
}
