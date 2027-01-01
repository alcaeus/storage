<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/** @internal */
enum WriteType: string
{
    case Insert = 'insert';
    case Update = 'update';
    case Delete = 'delete';
}
