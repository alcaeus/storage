<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Rest\Exception;

use Alcaeus\Storage\Exception\StorageException;
use RuntimeException;

class UnexpectedResponse extends RuntimeException implements StorageException
{
}
