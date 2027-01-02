<?php

declare(strict_types=1);

namespace Alcaeus\Storage\MongoDB;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\BatchReader;
use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use MongoDB\BSON\Document;
use MongoDB\Collection;
use MongoDB\Driver\Session;

use function array_fill_keys;
use function array_map;
use function assert;
use function is_array;
use function is_object;
use function sprintf;

/** Reads and writes the documents of a collection */
class CollectionAdapter implements BatchReader, Writer
{
    /** Documents are read as they are, and the codecs convert them */
    private const TYPE_MAP = ['root' => 'bson'];

    /** @internal Use MongoDBStorage::collection() */
    public function __construct(
        private readonly Collection $collection,
        protected readonly Connection $connection,
        private readonly Format $format,
    ) {
    }

    public function format(): Format
    {
        return $this->format;
    }

    public function find(string $identifierField, mixed $identifier): ?Document
    {
        $document = $this->collection->findOne(
            $this->filter([$identifierField => $identifier]),
            ['typeMap' => self::TYPE_MAP, ...$this->options()],
        );
        assert($document === null || $document instanceof Document);

        return $document;
    }

    /**
     * @param non-empty-list<mixed> $identifiers
     *
     * @return iterable<mixed>
     */
    public function findMany(string $identifierField, array $identifiers): iterable
    {
        return $this->collection->find(
            (object) [$identifierField => ['$in' => $identifiers]],
            ['typeMap' => self::TYPE_MAP, ...$this->options()],
        );
    }

    /** @return iterable<mixed> */
    public function findBy(Query $query): iterable
    {
        if (! $query instanceof FindQuery) {
            throw new UnsupportedQuery(sprintf('"%s" is not a %s.', $query::class, FindQuery::class));
        }

        return $this->collection->find(
            (object) $query->filter,
            [...$query->options, 'typeMap' => self::TYPE_MAP, ...$this->options()],
        );
    }

    public function insert(string $identifierField, mixed $record): void
    {
        assert(is_array($record) || is_object($record));

        $this->collection->insertOne($record, $this->options());
    }

    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void
    {
        $update = [];
        if ($changes->set !== []) {
            $update['$set'] = $changes->set;
        }

        if ($changes->unset !== []) {
            $update['$unset'] = array_fill_keys($changes->unset, 1);
        }

        $result = $this->collection->updateOne(
            $this->filter([$identifierField => $identifier]),
            $update,
            $this->options(),
        );

        if ($result->getMatchedCount() === 0) {
            throw new RecordNotFound($identifier);
        }
    }

    public function delete(string $identifierField, mixed $identifier): void
    {
        $result = $this->collection->deleteOne($this->filter([$identifierField => $identifier]), $this->options());

        if ($result->getDeletedCount() === 0) {
            throw new RecordNotFound($identifier);
        }
    }

    /**
     * Compares with "$eq", so that a value can never be taken as a query operator
     *
     * @param array<string, mixed> $criteria
     */
    private function filter(array $criteria): object
    {
        return (object) array_map(static fn (mixed $value) => ['$eq' => $value], $criteria);
    }

    /** @return array{session?: Session} */
    private function options(): array
    {
        return $this->connection->session === null ? [] : ['session' => $this->connection->session];
    }
}
