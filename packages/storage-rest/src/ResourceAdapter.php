<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Rest\Exception\UnexpectedResponse;
use stdClass;

use function assert;

/** Reads and writes a resource of a service. There are no transactions */
final class ResourceAdapter extends ReadOnlyResourceAdapter implements Writer
{
    public function insert(string $identifierField, mixed $record): void
    {
        assert($record instanceof stdClass);

        $this->transport->send($this->dialect->insert($this->resource, $record))
            ?? throw new UnexpectedResponse('The resource was not found.');
    }

    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void
    {
        assert($record instanceof stdClass);

        $this->transport->send($this->dialect->update($this->resource, $identifier, $changes, $record))
            ?? throw new RecordNotFound($identifier);
    }

    public function delete(string $identifierField, mixed $identifier): void
    {
        $this->transport->send($this->dialect->delete($this->resource, $identifier))
            ?? throw new RecordNotFound($identifier);
    }
}
