<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Format;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Symfony\Component\TypeInfo\Type;

/** How a kind of storage represents values */
interface Format
{
    /**
     * @param Type<mixed>       $type
     * @param ReferenceResolver $resolver Provides the objects and identifiers for all references in the value
     */
    public function codecFor(Type $type, MetadataRegistry $registry, ReferenceResolver $resolver): Codec;
}
