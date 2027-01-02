<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\RecordNotFound;

interface Writer extends StorageAdapter
{
    /** @param mixed $record A record, which holds its identifier */
    public function insert(string $identifierField, mixed $record): void;

    /**
     * @param Changes $changes The changed fields, for locations that can update parts of a record
     * @param mixed   $record  The whole record, for locations that can only replace it. It only has the mapped fields
     *
     * @throws RecordNotFound
     */
    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void;

    /** @throws RecordNotFound */
    public function delete(string $identifierField, mixed $identifier): void;
}
