<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\DBAL;

use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use DateTime;
use stdClass;
use Symfony\Component\Uid\Uuid;

#[MappedObject]
class Record
{
    #[Field]
    public ?DateTime $when = null;

    #[Field]
    public ?stdClass $plain = null;

    #[Field]
    public ?Price $price = null;

    public function __construct(
        #[Id]
        public readonly Uuid $id,
    ) {
    }
}
