<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Test\Model;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

/** Referenced by articles, and refers to itself */
#[MappedObject]
class Author
{
    #[Reference(store: 'authors')]
    public ?Author $mentor = null;

    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field]
        public string $name,
    ) {
    }
}
