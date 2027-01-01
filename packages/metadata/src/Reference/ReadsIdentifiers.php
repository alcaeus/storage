<?php

declare(strict_types=1);

namespace Alcaeus\Metadata\Reference;

use Alcaeus\Metadata\Exception\Reference\MissingIdentifier;
use Alcaeus\Metadata\Exception\Reference\NotReferenceable;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\StoreMetadata;

/** For resolvers that take the identifier of a referenced object from its identifier property */
trait ReadsIdentifiers
{
    /**
     * @param StoreMetadata<T> $store
     * @param T                $object
     *
     * @template T of object
     */
    public function getIdentifier(StoreMetadata $store, object $object, MetadataRegistry $registry): mixed
    {
        $identifier = $registry->getMetadata($store->className)->identifier
            ?? throw new NotReferenceable($store->className);

        if (! $identifier->property->isInitialized($object) || $identifier->getValue($object) === null) {
            throw new MissingIdentifier($store->className);
        }

        return $identifier->getValue($object);
    }
}
