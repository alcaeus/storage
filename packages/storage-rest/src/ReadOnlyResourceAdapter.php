<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Query;
use Alcaeus\Storage\Rest\Exception\UnexpectedResponse;
use stdClass;

use function array_slice;
use function count;

/** Reads a resource of a service */
class ReadOnlyResourceAdapter implements Reader
{
    /** @internal Use RestStorage */
    public function __construct(
        protected readonly Transport $transport,
        protected readonly Dialect $dialect,
        protected readonly string $resource,
        private readonly Format $format,
    ) {
    }

    public function format(): Format
    {
        return $this->format;
    }

    public function find(string $identifierField, mixed $identifier): ?stdClass
    {
        $response = $this->transport->send($this->dialect->find($this->resource, $identifier));

        return $response === null ? null : $this->dialect->record($this->transport->decode($response));
    }

    /** @return list<stdClass> */
    public function findBy(Query $query): array
    {
        $limit = $query instanceof QueryParameters ? $query->maxRecords : null;
        if ($limit === 0) {
            return [];
        }

        $call = $this->dialect->findBy($this->resource, $query);
        $records = [];

        // A service may return fewer records than asked for, and say where to find the rest
        do {
            $response = $this->transport->send($call)
                ?? throw new UnexpectedResponse('The resource was not found.');
            $page = $this->dialect->page($call, $response, $this->transport->decode($response));
            $records = [...$records, ...$page->records];
            $call = $page->next;
        } while ($call !== null && ($limit === null || count($records) < $limit));

        return array_slice($records, 0, $limit);
    }
}
