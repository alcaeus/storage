<?php

declare(strict_types=1);

namespace Alcaeus\Storage\DBAL;

/**
 * The value of a JSON column. Adapters can tell it apart from a string, as databases cannot compare JSON in a portable
 * way
 */
final readonly class JsonValue
{
    public function __construct(public string $json)
    {
    }
}
