<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;

#[MappedObject]
class Assigned
{
    #[Id]
    public string $id;
}
