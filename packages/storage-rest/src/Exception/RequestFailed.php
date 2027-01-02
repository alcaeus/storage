<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest\Exception;

use Alcaeus\Storage\Exception\StorageException;
use Alcaeus\Storage\Rest\Call;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function sprintf;

class RequestFailed extends RuntimeException implements StorageException
{
    public function __construct(Call $call, public readonly ResponseInterface $response)
    {
        parent::__construct(sprintf(
            '%s %s failed with status %d.',
            $call->method,
            $call->path,
            $response->getStatusCode(),
        ), $response->getStatusCode());
    }
}
