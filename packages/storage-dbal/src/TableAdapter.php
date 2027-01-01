<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Storage\Adapter\Transactional;
use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\RecordNotFound;
use Closure;
use Doctrine\DBAL\ParameterType;

use function array_fill_keys;
use function assert;
use function is_array;

/** Reads and writes the rows of a table */
final class TableAdapter extends ViewAdapter implements Writer, Transactional
{
    public function insert(string $identifierField, mixed $record): void
    {
        assert(is_array($record));

        [$data, $types] = $this->columns($record);
        $this->connection->insert($this->table(), $data, $types);
    }

    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void
    {
        [$data, $types] = $this->columns([...$changes->set, ...array_fill_keys($changes->unset, null)]);
        $column = $this->quote($identifierField);

        $affected = $this->connection->update(
            $this->table(),
            $data,
            [$column => $identifier],
            [...$types, $column => $this->type($identifier)],
        );

        // Some databases only count rows that have other values afterwards
        if ((int) $affected === 0 && $this->find($identifierField, $identifier) === null) {
            throw new RecordNotFound($identifier);
        }
    }

    public function delete(string $identifierField, mixed $identifier): void
    {
        $column = $this->quote($identifierField);
        $affected = $this->connection->delete(
            $this->table(),
            [$column => $identifier],
            [$column => $this->type($identifier)],
        );

        if ((int) $affected === 0) {
            throw new RecordNotFound($identifier);
        }
    }

    public function transactionScope(): object
    {
        return $this->connection;
    }

    public function transactional(Closure $operations): void
    {
        $this->connection->transactional(static function () use ($operations): void {
            $operations();
        });
    }

    /**
     * @param array<mixed> $values By column name
     *
     * @return array{array<string, mixed>, array<string, ParameterType>} Values and types by quoted name
     */
    private function columns(array $values): array
    {
        $data = [];
        $types = [];
        foreach ($values as $name => $value) {
            $column = $this->quote((string) $name);
            $value = $value instanceof JsonValue ? $value->json : $value;
            $data[$column] = $value;
            $types[$column] = $this->type($value);
        }

        return [$data, $types];
    }
}
