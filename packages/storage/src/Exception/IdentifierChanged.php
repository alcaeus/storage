<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function sprintf;

class IdentifierChanged extends RuntimeException implements StorageException
{
    public function __construct(string $storeName)
    {
        parent::__construct(sprintf('The identifier of an object in store "%s" was changed.', $storeName));
    }
}
