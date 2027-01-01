<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/**
 * What the manager knows about an object
 *
 * @internal
 */
final class ManagedObject
{
    /** @var mixed A record to hydrate the object with, instead of reading one */
    public mixed $record = null;

    /**
     * @param mixed  $identifier The PHP value of the identifier
     * @param string $key        Identifies the object within its store
     */
    public function __construct(
        public readonly string $storeName,
        public readonly mixed $identifier,
        public readonly string $key,
    ) {
    }
}
