<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Attribute;

use Alcaeus\Metadata\FieldMetadata;
use Attribute;
use ReflectionProperty;
use Symfony\Component\TypeInfo\Type;

#[Attribute(Attribute::TARGET_PROPERTY)]
final class Id extends Field
{
    /**
     * @param Type<mixed>|string|null $type
     * @param bool                    $generated Whether the storage generates the identifier when the object is saved
     */
    public function __construct(
        Type|string|null $type = null,
        ?string $fieldName = null,
        public readonly bool $generated = false,
    ) {
        parent::__construct(
            fieldName: $fieldName,
            type: $type,
        );
    }

    public function createMetadata(ReflectionProperty $reflectionProperty): FieldMetadata
    {
        $field = parent::createMetadata($reflectionProperty);

        return new FieldMetadata($field->property, $field->fieldName, $field->type, $this->generated);
    }
}
