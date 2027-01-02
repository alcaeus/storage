<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class UnpersistedReference extends RuntimeException implements StorageException
{
    public function __construct(string $className, string $storeName)
    {
        parent::__construct(sprintf('An object of class "%s" in store "%s" is referenced, but has not been persisted.', $className, $storeName));
    }
}
