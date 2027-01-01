<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Adapter\Transactional;
use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Query;
use ArrayObject;
use Closure;
use RuntimeException;

use function json_encode;

/** Notes the writes of all adapters sharing a log, and fails on demand */
class RecordingAdapter implements Reader, Writer, Transactional
{
    public readonly InMemoryAdapter $adapter;

    public ?string $failOn = null;

    /** How often a transaction is run again before it is committed */
    public int $retries = 0;

    /** @param ArrayObject<int, string> $log */
    public function __construct(
        private readonly string $name,
        private readonly ArrayObject $log,
        private readonly ?object $scope = null,
    ) {
        $this->adapter = new InMemoryAdapter();
    }

    public function format(): Format
    {
        return $this->adapter->format();
    }

    public function find(string $identifierField, mixed $identifier): mixed
    {
        return $this->adapter->find($identifierField, $identifier);
    }

    /** @return iterable<mixed> */
    public function findBy(Query $query): iterable
    {
        return $this->adapter->findBy($query);
    }

    public function insert(string $identifierField, mixed $record): void
    {
        $this->write('insert', (array) $record);

        $this->adapter->insert($identifierField, $record);
    }

    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void
    {
        $this->write('update', $changes->set + ($changes->unset === [] ? [] : ['unset' => $changes->unset]));
        $this->adapter->update($identifierField, $identifier, $changes, $record);
    }

    public function delete(string $identifierField, mixed $identifier): void
    {
        $this->write('delete', [$identifierField => $identifier]);
        $this->adapter->delete($identifierField, $identifier);
    }

    public function transactionScope(): object
    {
        return $this->scope ?? $this;
    }

    public function transactional(Closure $operations): void
    {
        $this->log[] = 'begin';
        for ($i = 0; $i < $this->retries; $i++) {
            try {
                $this->adapter->transactional(static function () use ($operations): void {
                    $operations();

                    throw new RuntimeException('Transient error');
                });
            } catch (RuntimeException) {
                $this->log[] = 'retry';
            }
        }

        $this->adapter->transactional($operations);
        $this->log[] = 'commit';
    }

    /** @param array<mixed> $values */
    private function write(string $type, array $values): void
    {
        $this->log[] = $type . ' ' . $this->name . ' ' . json_encode($values);

        if ($this->failOn === $type) {
            throw new RuntimeException('Failed on purpose.');
        }
    }
}
