<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;

class ManagerClosed extends RuntimeException implements StorageException
{
    public function __construct()
    {
        parent::__construct('The object manager is closed, as writing failed. Create a new one.');
    }
}
