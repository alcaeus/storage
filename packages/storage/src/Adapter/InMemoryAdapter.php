<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\Json\JsonFormat;
use stdClass;

use function array_map;
use function serialize;
use function unserialize;

/** Keeps records in memory, for tests. Records are JSON objects, so the format has to be one that creates those */
final class InMemoryAdapter implements Reader
{
    /** @var list<stdClass> */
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
        foreach ($this->records as $record) {
            if (serialize($record->$identifierField ?? null) === serialize($identifier)) {
                return $this->copy($record);
            }
        }

        return null;
    }

    /** Values may be objects, which must not be shared with the caller */
    private function copy(stdClass $record): stdClass
    {
        $copy = unserialize(serialize($record));

        return $copy instanceof stdClass ? $copy : new stdClass();
    }
}
