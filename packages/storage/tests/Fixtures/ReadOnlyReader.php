<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Storage\Adapter\Reader;

/** For stubs of a reader that cannot write */
interface ReadOnlyReader extends Reader
{
}
