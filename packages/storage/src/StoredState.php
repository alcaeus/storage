<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use function array_diff_key;
use function array_fill_keys;
use function array_intersect_key;
use function array_map;
use function serialize;

/**
 * What the record of an object holds, as it was last read or written
 *
 * @internal
 */
final readonly class StoredState
{
    /**
     * @param array<string, string> $fields     The encoded fields except the identifier, serialized so that changes can be
     *                                          detected, by their name in the record
     * @param References            $references The objects the record refers to
     * @param array<string, object> $nullable   The ones in nullable reference properties, by stored field name
     */
    public function __construct(
        public array $fields = [],
        public References $references = new References(),
        public array $nullable = [],
    ) {
    }

    /**
     * @param list<string> $names Nullable references that were emptied
     *
     * @return self The state without them
     */
    public function without(array $names): self
    {
        $cleared = array_fill_keys($names, null);
        $references = clone $this->references;
        foreach (array_intersect_key($this->nullable, $cleared) as $target) {
            $references->remove($target);
        }

        return new self(
            [...$this->fields, ...array_map(serialize(...), $cleared)],
            $references,
            array_diff_key($this->nullable, $cleared),
        );
    }
}
