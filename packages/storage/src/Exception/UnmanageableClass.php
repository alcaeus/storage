<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class UnmanageableClass extends RuntimeException implements StorageException
{
    public function __construct(string $className)
    {
        parent::__construct(sprintf('Objects of class "%s" cannot be managed, as it has no identifier.', $className));
    }
}
