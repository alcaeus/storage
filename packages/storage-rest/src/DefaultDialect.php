<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use Alcaeus\Storage\Rest\Exception\UnexpectedResponse;
use Psr\Http\Message\ResponseInterface;
use stdClass;

use function array_fill_keys;
use function array_is_list;
use function array_map;
use function http_build_query;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function rawurlencode;
use function sprintf;

use const PHP_QUERY_RFC3986;

/**
 * GET, PATCH and DELETE on "/{resource}/{identifier}", and GET and POST on "/{resource}". Bodies are the records
 * themselves. Extend this class to change parts of it
 */
class DefaultDialect implements Dialect
{
    public function find(string $resource, mixed $identifier): Call
    {
        return new Call('GET', $this->itemPath($resource, $identifier));
    }

    public function findBy(string $resource, Query $query): Call
    {
        if (! $query instanceof QueryParameters) {
            throw new UnsupportedQuery(sprintf('"%s" is not a %s.', $query::class, QueryParameters::class));
        }

        $parameters = array_map(
            static fn (mixed $value) => is_bool($value) ? ($value ? 'true' : 'false') : $value,
            $query->parameters,
        );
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

        // These would address the collection or its parent instead of an item, as dots are not encoded
        if (in_array((string) $identifier, ['', '.', '..'], true)) {
            throw new UnsupportedQuery(sprintf('"%s" cannot be an identifier in a URL.', $identifier));
        }

        return $this->collectionPath($resource) . '/' . rawurlencode((string) $identifier);
    }
}
