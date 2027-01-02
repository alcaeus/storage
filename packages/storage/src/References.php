<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use function spl_object_id;

/**
 * The references that are encoded for an object
 *
 * @internal
 */
final class References
{
    /** @var array<int, int> Number of references by object ID */
    public array $counts = [];

    /** @var array<int, object> The referenced objects by object ID */
    public array $targets = [];

    /**
     * @param bool               $requirePersisted Whether referencing an unknown object fails
     * @param array<int, object> $deferred         Referenced objects to encode as empty
     * @param array<int, object> $known            Objects the record already refers to
     */
    public function __construct(
        public readonly bool $requirePersisted = true,
        public readonly array $deferred = [],
        public readonly array $known = [],
    ) {
    }

    public function add(object $object): void
    {
        $id = spl_object_id($object);
        // A reference that is left empty is not in the record
        if (isset($this->deferred[$id])) {
            return;
        }

        $this->counts[$id] = ($this->counts[$id] ?? 0) + 1;
        $this->targets[$id] = $object;
    }

    public function remove(object $object): void
    {
        $id = spl_object_id($object);
        unset($this->counts[$id], $this->targets[$id]);
    }
}
