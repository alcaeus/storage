<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function get_debug_type;
use function json_encode;
use function sprintf;

class ObjectNotFound extends RuntimeException implements StorageException
{
    public function __construct(string $storeName, mixed $identifier)
    {
        parent::__construct(sprintf('There is no object with identifier %s in store "%s".', json_encode($identifier) ?: get_debug_type($identifier), $storeName));
    }
}
