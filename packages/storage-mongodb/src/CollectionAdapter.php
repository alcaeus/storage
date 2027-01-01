<?php

declare(strict_types=1);

namespace Alcaeus\Storage\MongoDB;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Direction;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Query;
use MongoDB\BSON\Document;
use MongoDB\Collection;
use MongoDB\Driver\Session;

use function array_fill_keys;
use function array_map;
use function assert;
use function is_array;
use function is_object;

/** Reads and writes the documents of a collection */
class CollectionAdapter implements Reader, Writer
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

    /** @return iterable<mixed> */
    public function findBy(Query $query): iterable
    {
        // MongoDB takes a limit of zero as no limit
        if ($query->limit === 0) {
            return [];
        }

        $options = ['typeMap' => self::TYPE_MAP, 'skip' => $query->offset, ...$this->options()];
        if ($query->limit !== null) {
            $options['limit'] = $query->limit;
        }

        if ($query->order !== []) {
            $options['sort'] = array_map(
                static fn (Direction $direction) => $direction === Direction::Ascending ? 1 : -1,
                $query->order,
            );
        }

        return $this->collection->find($this->filter($query->criteria), $options);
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
