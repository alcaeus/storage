<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Test\Model;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\MappedObject;

/** Embedded in articles */
#[MappedObject]
class Source
{
    public function __construct(
        #[Field]
        public string $title,
        #[Field]
        public int $year,
    ) {
    }
}
