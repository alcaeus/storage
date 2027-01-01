<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Adapter;

use Alcaeus\Metadata\Format\Format;

/**
 * Reads and writes the records of one location, such as a table or a collection. Adapters know nothing about objects:
 * they only see records, field names and values as the format stores them. What an adapter can do is declared by the
 * interfaces it implements
 */
interface StorageAdapter
{
    /** How the location represents values */
    public function format(): Format;
}
