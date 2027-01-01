<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class NotWritable extends RuntimeException implements StorageException
{
    public function __construct(string $storeName)
    {
        parent::__construct(sprintf('Store "%s" cannot be written.', $storeName));
    }
}
