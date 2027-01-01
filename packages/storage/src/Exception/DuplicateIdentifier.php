<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

use function get_debug_type;
use function json_encode;
use function sprintf;

class DuplicateIdentifier extends RuntimeException implements StorageException
{
    public function __construct(mixed $identifier)
    {
        parent::__construct(sprintf('There is already an object with identifier %s.', json_encode($identifier) ?: get_debug_type($identifier)));
    }
}
