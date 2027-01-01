<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Exception\Mapping;

use Alcaeus\Metadata\Exception\MetadataException;
use RuntimeException;

use function sprintf;

class UnknownProperty extends RuntimeException implements MetadataException
{
    public function __construct(string $className, string $propertyName)
    {
        parent::__construct(sprintf('Property "%s::$%s" is not mapped.', $className, $propertyName));
    }
}
