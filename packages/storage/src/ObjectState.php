<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/** @internal */
enum ObjectState
{
    case New;
    case Managed;
    case Removed;
}
