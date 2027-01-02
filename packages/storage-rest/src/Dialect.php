<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;
use Psr\Http\Message\ResponseInterface;
use stdClass;

/**
 * How a service wants to be talked to. Bodies are passed as decoded by json_decode(), so objects are instances of
 * stdClass
 */
interface Dialect
{
    public function find(string $resource, mixed $identifier): Call;

    /** @throws UnsupportedQuery */
    public function findBy(string $resource, Query $query): Call;

    public function insert(string $resource, stdClass $record): Call;

    public function update(string $resource, mixed $identifier, Changes $changes, stdClass $record): Call;

    public function delete(string $resource, mixed $identifier): Call;

    /** The record of a response to find() */
    public function record(mixed $body): stdClass;

    /** The records of a response to findBy(), or to the request for a further page */
    public function page(Call $call, ResponseInterface $response, mixed $body): Page;
}
