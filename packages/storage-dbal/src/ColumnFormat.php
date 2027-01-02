<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Codec\PlainObjectCodec;
use Alcaeus\Metadata\Format\BaseFormat;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\ObjectMetadata;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\TypeIdentifier;

/**
 * The values of single columns. Anything that does not fit into one is stored as JSON
 *
 * @internal
 */
final class ColumnFormat extends BaseFormat
{
    public function __construct(private readonly string $dateTimeFormat, private readonly JsonFormat $json)
    {
    }

    /** @param Type<mixed> $type */
    public function codecFor(Type $type, MetadataRegistry $registry, ReferenceResolver $resolver): Codec
    {
        $isArray = $type instanceof Type\CollectionType
            || ($type instanceof Type\BuiltinType && $type->getTypeIdentifier() === TypeIdentifier::ARRAY);

        return $isArray
            ? new JsonColumnCodec($this->json->codecFor($type, $registry, $resolver))
            : parent::codecFor($type, $registry, $resolver);
    }

    protected function dateTimeCodec(string $className): Codec
    {
        return new SqlDateTimeCodec($className, $this->dateTimeFormat);
    }

    protected function mappedObjectCodec(
        ObjectMetadata $metadata,
        MetadataRegistry $registry,
        ReferenceResolver $resolver,
    ): Codec {
        return new JsonColumnCodec($this->json->codecFor(Type::object($metadata->className), $registry, $resolver));
    }

    protected function plainObjectCodec(string $className): Codec
    {
        return new JsonColumnCodec(new PlainObjectCodec($className));
    }
}
