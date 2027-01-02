<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/** The fields of a record that changed. All field names and values are as stored */
final readonly class Changes
{
    /**
     * @param array<string, mixed> $set   Fields with a new value
     * @param list<string>         $unset Fields that no longer have a value
     */
    public function __construct(
        public array $set,
        public array $unset = [],
    ) {
    }
}
