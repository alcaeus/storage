<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Fixtures;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

/** Has references that cannot be left empty, and references within an embedded object and a list */
#[MappedObject]
class Node
{
    public function __construct(
        #[Id]
        public int $id,
    ) {
    }

    #[Reference(store: 'nodes')]
    public Node $parent;

    #[Reference(store: 'nodes')]
    public ?Node $next = null;

    /** @var list<Node> */
    #[Reference(store: 'nodes')]
    public array $others = [];

    #[Field]
    public ?Link $link = null;
}
