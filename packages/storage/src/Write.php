<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/**
 * A write that a flush has planned
 *
 * @internal
 */
final readonly class Write
{
    /** @param list<object> $deferred Referenced objects whose identifier is left empty for now */
    public function __construct(
        public WriteType $type,
        public object $object,
        public ManagedObject $managed,
        public array $deferred = [],
    ) {
    }
}
