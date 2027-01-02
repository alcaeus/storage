<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

#[MappedObject]
class Link
{
    public function __construct(
        #[Reference(store: 'users')]
        public User $user,
    ) {
    }
}
