<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest;

/** A request to a service */
final readonly class Call
{
    /**
     * @param string                $path    Relative to the base URI of the service, and may include a query string
     * @param mixed                 $body    Sent as JSON, unless it is null
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $method,
        public string $path,
        public mixed $body = null,
        public array $headers = [],
    ) {
    }
}
