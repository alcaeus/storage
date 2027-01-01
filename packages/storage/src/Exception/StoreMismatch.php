<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class StoreMismatch extends RuntimeException implements StorageException
{
    public function __construct(string $expected, string $actual)
    {
        parent::__construct(sprintf('The object belongs to store "%s" and cannot be used as an object of store "%s".', $actual, $expected));
    }
}
