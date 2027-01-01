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
        $result = $this->transport->send($this->dialect->find($this->resource, $identifier));

        return $result === null ? null : $this->dialect->record($result[1]);
    }

    /** @return list<stdClass> */
    public function findBy(Query $query): array
    {
        if ($query->limit === 0) {
            return [];
        }

        $call = $this->dialect->findBy($this->resource, $query);
        $records = [];

        // A service may return fewer records than asked for, and say where to find the rest
        do {
            [$response, $body] = $this->transport->send($call)
                ?? throw new UnexpectedResponse('The resource was not found.');
            $page = $this->dialect->page($call, $response, $body);
            $records = [...$records, ...$page->records];
            $call = $page->next;
        } while ($call !== null && ($query->limit === null || count($records) < $query->limit));

        return array_slice($records, 0, $query->limit);
    }
}
