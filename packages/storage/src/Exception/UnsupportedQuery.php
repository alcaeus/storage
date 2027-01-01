<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class UnsupportedQuery extends RuntimeException implements StorageException
{
    public function __construct(string $reason)
    {
        parent::__construct(sprintf('The query is not supported: %s', $reason));
    }
}
