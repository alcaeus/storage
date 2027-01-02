<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class NotManaged extends RuntimeException implements StorageException
{
    public function __construct(string $className)
    {
        parent::__construct(sprintf('The object of class "%s" is not managed.', $className));
    }
}
