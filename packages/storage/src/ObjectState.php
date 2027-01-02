<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/** @internal */
enum ObjectState
{
    case New;
    case Managed;
    case Removed;
    /** Without a record: it was deleted, or it is a reference to nothing. Not in the identity map */
    case Gone;
}
