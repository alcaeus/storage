<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Direction;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use Alcaeus\Storage\Rest\Exception\UnexpectedResponse;
use Psr\Http\Message\ResponseInterface;
use stdClass;

use function array_fill_keys;
use function array_is_list;
use function array_key_exists;
use function http_build_query;
use function implode;
use function is_array;
use function is_bool;
use function is_int;
use function is_scalar;
use function is_string;
use function rawurlencode;
use function sprintf;

use const PHP_QUERY_RFC3986;

/**
 * GET, PATCH and DELETE on "/{resource}/{identifier}", and GET and POST on "/{resource}". Bodies are the records
 * themselves. Criteria are query parameters, with the order in "sort" and "limit" and "offset". Extend this class to
 * change parts of it
 */
class DefaultDialect implements Dialect
{
    public function find(string $resource, mixed $identifier): Call
    {
        return new Call('GET', $this->itemPath($resource, $identifier));
    }

    public function findBy(string $resource, Query $query): Call
    {
        $parameters = [];
        foreach ($query->criteria as $field => $value) {
            if (! is_scalar($value)) {
                throw new UnsupportedQuery(sprintf('only scalar values can be sent for "%s", and not null.', $field));
            }

            $parameters[$field] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }

        $reserved = [];
        if ($query->order !== []) {
            $sort = [];
            foreach ($query->order as $field => $direction) {
                $sort[] = ($direction === Direction::Descending ? '-' : '') . $field;
            }

            $reserved['sort'] = implode(',', $sort);
        }

        if ($query->limit !== null) {
            $reserved['limit'] = $query->limit;
        }

        if ($query->offset !== 0) {
            $reserved['offset'] = $query->offset;
        }

        foreach ($reserved as $name => $value) {
            if (array_key_exists($name, $parameters)) {
                throw new UnsupportedQuery(sprintf('a field named "%s" cannot be compared.', $name));
            }

            $parameters[$name] = $value;
        }

        $queryString = http_build_query($parameters, encoding_type: PHP_QUERY_RFC3986);

        return new Call('GET', $this->collectionPath($resource) . ($queryString === '' ? '' : '?' . $queryString));
    }

    public function insert(string $resource, stdClass $record): Call
    {
        return new Call('POST', $this->collectionPath($resource), $record);
    }

    public function update(string $resource, mixed $identifier, Changes $changes, stdClass $record): Call
    {
        $body = (object) [...$changes->set, ...array_fill_keys($changes->unset, null)];

        return new Call('PATCH', $this->itemPath($resource, $identifier), $body);
    }

    public function delete(string $resource, mixed $identifier): Call
    {
        return new Call('DELETE', $this->itemPath($resource, $identifier));
    }

    public function record(mixed $body): stdClass
    {
        return $body instanceof stdClass ? $body : throw new UnexpectedResponse('Expected a JSON object.');
    }

    public function page(Call $call, ResponseInterface $response, mixed $body): Page
    {
        if (! is_array($body) || ! array_is_list($body)) {
            throw new UnexpectedResponse('Expected a JSON array.');
        }

        $records = [];
        foreach ($body as $record) {
            $records[] = $this->record($record);
        }

        return new Page($records);
    }

    protected function collectionPath(string $resource): string
    {
        return $resource;
    }

    protected function itemPath(string $resource, mixed $identifier): string
    {
        if (! is_int($identifier) && ! is_string($identifier)) {
            throw new UnsupportedQuery('only integers and strings can be identifiers in a URL.');
        }

        return $this->collectionPath($resource) . '/' . rawurlencode((string) $identifier);
    }
}
