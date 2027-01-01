<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Direction;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;

use function array_map;
use function explode;
use function implode;
use function is_bool;
use function is_int;
use function sprintf;

/** Reads the rows of a view */
class ViewAdapter implements Reader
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

    /** @return list<array<string, mixed>> */
    public function findBy(Query $query): array
    {
        $builder = $this->select();

        foreach ($query->criteria as $field => $value) {
            if ($value instanceof JsonValue) {
                throw new UnsupportedQuery(sprintf('databases cannot compare the JSON column "%s" in a portable way.', $field));
            }

            $this->where($builder, $field, $value);
        }

        foreach ($query->order as $field => $direction) {
            $builder->addOrderBy($this->quote($field), $direction === Direction::Ascending ? 'ASC' : 'DESC');
        }

        $builder->setFirstResult($query->offset)->setMaxResults($query->limit);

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
        return $this->connection->createQueryBuilder()->select('*')->from($this->table());
    }

    private function where(QueryBuilder $builder, string $field, mixed $value): void
    {
        $column = $this->quote($field);

        $builder->andWhere($value === null
            ? $builder->expr()->isNull($column)
            : $builder->expr()->eq($column, $builder->createPositionalParameter($value, $this->type($value))));
    }
}
