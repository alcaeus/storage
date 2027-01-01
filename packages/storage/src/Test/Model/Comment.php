<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Test\Model;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

/** Refers to objects of its own store, without another side to refer back to */
#[MappedObject]
class Comment
{
    #[Reference(store: 'comments')]
    public ?Comment $replyTo = null;

    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field]
        public string $text,
    ) {
    }
}
