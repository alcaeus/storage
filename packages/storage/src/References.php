<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use function spl_object_id;

/**
 * Notes the references that are encoded for an object during a flush
 *
 * @internal
 */
final class References
{
    /** @var array<int, int> Number of references by object ID */
    public array $counts = [];

    /**
     * @param bool               $requirePersisted Whether referencing an unknown object fails
     * @param array<int, object> $deferred         Referenced objects to encode as empty
     */
    public function __construct(
        public readonly bool $requirePersisted = true,
        public readonly array $deferred = [],
    ) {
    }

    public function add(object $object): void
    {
        $id = spl_object_id($object);
        $this->counts[$id] = ($this->counts[$id] ?? 0) + 1;
    }
}
