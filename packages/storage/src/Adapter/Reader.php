<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

interface Reader extends StorageAdapter
{
    /** @return mixed The record with the identifier, or null if there is none */
    public function find(string $identifierField, mixed $identifier): mixed;
}
