<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Storage\Adapter\StorageAdapter;

/** An adapter without any capabilities */
class FormatOnlyAdapter implements StorageAdapter
{
    public function format(): Format
    {
        return new JsonFormat();
    }
}
