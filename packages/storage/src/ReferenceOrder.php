<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Closure;

use function array_any;
use function array_filter;
use function array_keys;
use function array_shift;
use function assert;

use const ARRAY_FILTER_USE_KEY;

/**
 * Orders objects so that each comes after the ones it refers to, which foreign keys need
 *
 * @internal
 */
final class ReferenceOrder
{
    /**
     * Where objects refer to each other in a cycle, one of them is placed before an object it refers to. Those
     * references are returned as deferred: they have to be left empty and written afterwards. A cycle without a
     * reference that can be deferred is left as it is
     *
     * @param array<int, object>           $objects    By object ID, in the preferred order
     * @param array<int, array<int, bool>> $references For each object ID, the referenced IDs among them, and whether that
     *                                                 reference can be deferred
     *
     * @return list<array{int, list<int>}> The object IDs with their deferred references
     */
    public static function sort(array $objects, array $references): array
    {
        $remaining = $objects;
        $sorted = [];

        while ($remaining !== []) {
            $pending = [];
            foreach (array_keys($remaining) as $id) {
                $pending[$id] = array_filter(
                    $references[$id] ?? [],
                    static fn (int $target) => isset($remaining[$target]),
                    ARRAY_FILTER_USE_KEY,
                );
            }

            $next = self::firstWithout($pending, static fn () => true)
                // Every object waits for another one, so there is a cycle to break
                ?? self::firstWithout($pending, static fn (bool $deferrable) => ! $deferrable, true)
                ?? self::firstWithout($pending, static fn () => false, true);
            assert($next !== null);

            $sorted[] = [$next, array_keys(array_filter($pending[$next]))];
            unset($remaining[$next]);
        }

        return $sorted;
    }

    /**
     * The first object without a pending reference that matches
     *
     * @param array<int, array<int, bool>> $pending
     * @param Closure(bool): bool          $matches Takes whether a reference can be deferred
     * @param bool                         $inCycle Whether the object has to be part of a cycle
     */
    private static function firstWithout(array $pending, Closure $matches, bool $inCycle = false): ?int
    {
        foreach ($pending as $id => $references) {
            if ($inCycle && ! self::reaches($pending, $id, $id)) {
                continue;
            }

            if (! array_any($references, static fn (bool $deferrable) => $matches($deferrable))) {
                return $id;
            }
        }

        return null;
    }

    /** @param array<int, array<int, bool>> $pending */
    private static function reaches(array $pending, int $from, int $to): bool
    {
        $queue = array_keys($pending[$from]);
        $seen = [];

        while ($queue !== []) {
            $id = array_shift($queue);
            if ($id === $to) {
                return true;
            }

            if (isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $queue = [...$queue, ...array_keys($pending[$id])];
        }

        return false;
    }
}
