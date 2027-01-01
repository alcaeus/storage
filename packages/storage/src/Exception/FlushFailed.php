<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Exception;

use RuntimeException;
use Throwable;

use function implode;
use function sprintf;

class FlushFailed extends RuntimeException implements StorageException
{
    /** @param list<string> $written The writes that are not rolled back */
    public function __construct(public readonly array $written, Throwable $previous)
    {
        parent::__construct(sprintf(
            'Flush failed: %s %s',
            $previous->getMessage(),
            $written === [] ? 'Nothing was written.' : 'Already written: ' . implode(', ', $written) . '.',
        ), previous: $previous);
    }
}
