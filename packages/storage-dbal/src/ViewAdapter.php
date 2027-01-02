<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\BatchReader;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;

use function array_chunk;
use function array_map;
use function explode;
use function implode;
use function is_bool;
use function is_float;
use function is_int;
use function sprintf;
use function var_export;

/** Reads the rows of a view */
class ViewAdapter implements BatchReader
{
    /** @internal Use DbalStorage */
    public function __construct(
        protected readonly Connection $connection,
        private readonly string $name,
        private readonly Format $format,
    ) {
    }

    public function format(): Format
    {
        return $this->format;
    }

    /** @return array<string, mixed>|null */
    public function find(string $identifierField, mixed $identifier): ?array
    {
        $builder = $this->select();
        $this->where($builder, $identifierField, $identifier);

        $row = $builder->executeQuery()->fetchAssociative();

        return $row === false ? null : $row;
    }

    /**
     * @param non-empty-list<mixed> $identifiers
     *
     * @return iterable<array<string, mixed>>
     */
    public function findMany(string $identifierField, array $identifiers): iterable
    {
        // Databases limit the number of parameters of a query
        foreach (array_chunk($identifiers, 1000) as $chunk) {
            $builder = $this->select();
            $placeholders = array_map(
                fn (mixed $identifier) => $builder->createPositionalParameter(
                    $this->parameter($identifier),
                    $this->type($identifier),
                ),
                $chunk,
            );
            $builder->where($builder->expr()->in($this->quote($identifierField), $placeholders));

            foreach ($builder->executeQuery()->fetchAllAssociative() as $row) {
                yield $row;
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public function findBy(Query $query): array
    {
        if (! $query instanceof SelectQuery) {
            throw new UnsupportedQuery(sprintf('"%s" is not a %s.', $query::class, SelectQuery::class));
        }

        $builder = $this->select();
        ($query->configure)($builder);

        return $builder->executeQuery()->fetchAllAssociative();
    }

    /** Quotes the name of the location, which may include a schema */
    protected function table(): string
    {
        return implode('.', array_map($this->quote(...), explode('.', $this->name)));
    }

    protected function quote(string $identifier): string
    {
        return $this->connection->getDatabasePlatform()->quoteSingleIdentifier($identifier);
    }

    /** The value to bind for a field */
    protected function parameter(mixed $value): mixed
    {
        return match (true) {
            $value instanceof JsonValue => $value->json,
            // Converting a float to a string for the database would round it
            is_float($value) => var_export($value, true),
            default => $value,
        };
    }

    protected function type(mixed $value): ParameterType
    {
        return match (true) {
            $value === null => ParameterType::NULL,
            // Bound as a string, false would be an empty one
            is_bool($value) => ParameterType::BOOLEAN,
            is_int($value) => ParameterType::INTEGER,
            default => ParameterType::STRING,
        };
    }

    private function select(): QueryBuilder
    {
        // Joined tables must not add columns, which could replace those of the location with the same name
        return $this->connection->createQueryBuilder()
            ->select(SelectQuery::ALIAS . '.*')
            ->from($this->table(), SelectQuery::ALIAS);
    }

    private function where(QueryBuilder $builder, string $field, mixed $value): void
    {
        $builder->andWhere($builder->expr()->eq(
            $this->quote($field),
            $builder->createPositionalParameter($this->parameter($value), $this->type($value)),
        ));
    }
}
