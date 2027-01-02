<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

/** @internal */
enum ObjectState
{
    case New;
    case Managed;
    case Removed;
    /** A reference that no record was found for. Stays in the identity map, as objects refer to it */
    case Missing;
    /** Deleted. Not in the identity map */
    case Gone;
}
