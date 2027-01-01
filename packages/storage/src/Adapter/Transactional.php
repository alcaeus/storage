<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Closure;

interface Transactional extends StorageAdapter
{
    /** Adapters returning the same object share their transactions, such as the tables of one connection */
    public function transactionScope(): object;

    /**
     * Runs the operations in a transaction, which is rolled back if they throw. The closure may be run again, such as
     * after a transient error
     *
     * @param Closure(): void $operations
     */
    public function transactional(Closure $operations): void;
}
