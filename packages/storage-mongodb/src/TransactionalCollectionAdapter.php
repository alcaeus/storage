<?php

declare(strict_types=1);

namespace Alcaeus\Storage\MongoDB;

use Alcaeus\Storage\Adapter\Transactional;
use Closure;

/** A collection that is written in transactions */
final class TransactionalCollectionAdapter extends CollectionAdapter implements Transactional
{
    public function transactionScope(): object
    {
        return $this->connection;
    }

    public function transactional(Closure $operations): void
    {
        $this->connection->transactional($operations);
    }
}
