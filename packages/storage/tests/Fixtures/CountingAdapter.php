<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\BatchReader;
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Query;

use function implode;

/** Notes what is read */
class CountingAdapter implements BatchReader
{
    /** @var list<string> */
    public array $reads = [];

    public function __construct(private readonly InMemoryAdapter $adapter)
    {
    }

    public function format(): Format
    {
        return $this->adapter->format();
    }

    public function find(string $identifierField, mixed $identifier): mixed
    {
        $this->reads[] = 'find ' . $identifier;

        return $this->adapter->find($identifierField, $identifier);
    }

    /** @return iterable<mixed> */
    public function findBy(Query $query): iterable
    {
        return $this->adapter->findBy($query);
    }

    /**
     * @param non-empty-list<mixed> $identifiers
     *
     * @return iterable<mixed>
     */
    public function findMany(string $identifierField, array $identifiers): iterable
    {
        $this->reads[] = 'findMany ' . implode(',', $identifiers);

        return $this->adapter->findMany($identifierField, $identifiers);
    }
}
