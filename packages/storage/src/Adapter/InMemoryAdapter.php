<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\DuplicateIdentifier;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use Closure;
use InvalidArgumentException;
use SortDirection;
use stdClass;
use Throwable;

use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function get_debug_type;
use function serialize;
use function sprintf;
use function unserialize;
use function usort;

/** Keeps records in memory, for tests. Records are JSON objects, so the format has to be one that creates those */
final class InMemoryAdapter implements BatchReader, Writer, Transactional
{
    /** @var array<int, stdClass> */
    private array $records = [];

    /** @param list<array<string, mixed>|stdClass> $records */
    public function __construct(array $records = [], private readonly Format $format = new JsonFormat())
    {
        $this->records = array_map(
            fn (array|stdClass $record): stdClass => $this->copy((object) $record),
            $records,
        );
    }

    public function format(): Format
    {
        return $this->format;
    }

    public function find(string $identifierField, mixed $identifier): ?stdClass
    {
        $index = $this->indexOf($identifierField, $identifier);

        return $index === null ? null : $this->copy($this->records[$index]);
    }

    /** @return list<stdClass> */
    public function findBy(Query $query): array
    {
        if (! $query instanceof InMemoryQuery) {
            throw new UnsupportedQuery(sprintf('"%s" is not an %s.', $query::class, InMemoryQuery::class));
        }

        $records = array_values(array_filter($this->records, static function (stdClass $record) use ($query): bool {
            foreach ($query->criteria as $field => $value) {
                if (serialize($record->$field ?? null) !== serialize($value)) {
                    return false;
                }
            }

            return true;
        }));

        usort($records, static function (stdClass $a, stdClass $b) use ($query): int {
            foreach ($query->order as $field => $direction) {
                $result = ($a->$field ?? null) <=> ($b->$field ?? null);
                if ($result !== 0) {
                    return $direction === SortDirection::Ascending ? $result : -$result;
                }
            }

            return 0;
        });

        $records = array_slice($records, $query->offset, $query->limit);

        $copies = [];
        foreach ($records as $record) {
            $copies[] = $this->copy($record);
        }

        return $copies;
    }

    /**
     * @param non-empty-list<mixed> $identifiers
     *
     * @return list<stdClass>
     */
    public function findMany(string $identifierField, array $identifiers): array
    {
        $records = [];
        foreach ($identifiers as $identifier) {
            $record = $this->find($identifierField, $identifier);
            if ($record === null) {
                continue;
            }

            $records[] = $record;
        }

        return $records;
    }

    public function insert(string $identifierField, mixed $record): void
    {
        $record = $this->copy($this->assertRecord($record));
        if ($this->indexOf($identifierField, $record->$identifierField ?? null) !== null) {
            throw new DuplicateIdentifier($record->$identifierField ?? null);
        }

        $this->records[] = $record;
    }

    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void
    {
        $index = $this->indexOf($identifierField, $identifier) ?? throw new RecordNotFound($identifier);
        $stored = $this->copy($this->records[$index]);

        foreach ($changes->set as $field => $value) {
            $stored->$field = $value;
        }

        foreach ($changes->unset as $field) {
            unset($stored->$field);
        }

        $this->records[$index] = $this->copy($stored);
    }

    public function delete(string $identifierField, mixed $identifier): void
    {
        unset($this->records[$this->indexOf($identifierField, $identifier) ?? throw new RecordNotFound($identifier)]);
    }

    public function transactionScope(): object
    {
        return $this;
    }

    public function transactional(Closure $operations): void
    {
        $records = $this->records;

        try {
            $operations();
        } catch (Throwable $exception) {
            // Stored records are never changed, only replaced, so the old array still holds the old values
            $this->records = $records;

            throw $exception;
        }
    }

    private function indexOf(string $identifierField, mixed $identifier): ?int
    {
        foreach ($this->records as $index => $record) {
            if (serialize($record->$identifierField ?? null) === serialize($identifier)) {
                return $index;
            }
        }

        return null;
    }

    private function assertRecord(mixed $record): stdClass
    {
        return $record instanceof stdClass
            ? $record
            : throw new InvalidArgumentException(sprintf('Expected a JSON object, got "%s".', get_debug_type($record)));
    }

    /** Values may be objects, which must not be shared with the caller */
    private function copy(stdClass $record): stdClass
    {
        return $this->assertRecord(unserialize(serialize($record)));
    }
}
