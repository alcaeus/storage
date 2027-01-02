<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\MongoDB\StringObjectIdCodec;
use Alcaeus\Metadata\Reference\ReferenceResolver;
use Alcaeus\Metadata\Type\ReferenceType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use MongoDB\BSON\ObjectId;
use Symfony\Component\TypeInfo\Type;

use function class_exists;

/**
 * Stores a mapped object as a row, with a column for each field. Embedded objects, lists and maps are stored in JSON
 * columns, as JsonFormat stores them
 */
final class SqlFormat implements Format
{
    private readonly ColumnFormat $columns;

    private readonly JsonFormat $json;

    /** @var array<class-string, true> */
    private array $registered = [];

    public function __construct(AbstractPlatform $platform)
    {
        $this->json = new JsonFormat();
        $this->columns = new ColumnFormat($platform->getDateTimeFormatString(), $this->json);
        // Registering works without ext-mongodb, as the codec is only used for values of the class
        $this->register(ObjectId::class, new StringObjectIdCodec());
    }

    /**
     * Uses the codec for all values of the class, both in columns and within JSON
     *
     * @param class-string $className
     */
    public function register(string $className, Codec $codec): void
    {
        $this->columns->register($className, $codec);
        $this->json->register($className, $codec);
        $this->registered[$className] = true;
    }

    /**
     * A mapped object becomes a row. Anything else is the value of a column, such as the identifier of a reference
     *
     * @param Type<mixed> $type
     */
    public function codecFor(Type $type, MetadataRegistry $registry, ReferenceResolver $resolver): Codec
    {
        if ($type instanceof Type\ObjectType && ! $type instanceof ReferenceType) {
            /** @var class-string $className */
            $className = $type->getClassName();
            $metadata = isset($this->registered[$className]) || ! class_exists($className)
                ? null
                : $registry->tryGetMetadata($className);

            if ($metadata !== null) {
                return new RowCodec($metadata, $this->columns, $registry, $resolver);
            }
        }

        return $this->columns->codecFor($type, $registry, $resolver);
    }
}
