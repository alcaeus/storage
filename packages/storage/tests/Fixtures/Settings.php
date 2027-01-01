<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\MappedObject;

#[MappedObject]
class Settings
{
    #[Field]
    public string $theme = 'light';
}
