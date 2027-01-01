<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

#[MappedObject]
class User
{
    #[Reference(store: 'users')]
    public ?User $mentor = null;

    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field(fieldName: 'fullName')]
        public string $name,
    ) {
    }
}
