<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Alcaeus\Metadata\MetadataRegistry;

use function array_fill_keys;
use function array_filter;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function in_array;

/**
 * Orders objects so that each comes after the ones it refers to, which foreign keys need
 *
 * The graph of the metadata says which classes can refer to each other. Objects are ordered by class along it, and only
 * the objects of classes that form a cycle are ordered by their references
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
    public static function sort(array $objects, array $references, MetadataRegistry $registry): array
    {
        $ids = [];
        foreach ($objects as $id => $object) {
            $ids[$object::class][] = $id;
        }

        $sorted = [];
        $classes = StronglyConnectedComponents::find(array_keys($ids), $registry->getLinkedClassNames(...));
        foreach ($classes as $component) {
            $members = array_merge(...array_values(array_intersect_key($ids, array_fill_keys($component, true))));
            if ($members === []) {
                continue;
            }

            // Objects of a class that cannot be part of a cycle cannot refer to each other
            $cyclic = count($component) > 1
                || in_array($component[0], $registry->getLinkedClassNames($component[0]), true);

            $sorted = [
                ...$sorted,
                ...$cyclic
                    ? self::sortByReferences($members, $references)
                    : array_map(static fn (int $id) => [$id, []], $members),
            ];
        }

        return $sorted;
    }

    /**
     * @param list<int>                    $ids
     * @param array<int, array<int, bool>> $references
     *
     * @return list<array{int, list<int>}>
     */
    private static function sortByReferences(array $ids, array $references): array
    {
        $members = array_fill_keys($ids, true);
        $sorted = [];

        $components = StronglyConnectedComponents::find(
            $ids,
            static fn (int $id) => array_keys(array_intersect_key($references[$id] ?? [], $members)),
        );
        foreach ($components as $component) {
            if (count($component) === 1) {
                $sorted[] = [$component[0], []];

                continue;
            }

            // Within a cycle, only the references that cannot be deferred decide the order
            $inCycle = array_fill_keys($component, true);
            $order = array_merge(...StronglyConnectedComponents::find(
                $component,
                static fn (int $id) => array_keys(array_filter(
                    array_intersect_key($references[$id], $inCycle),
                    static fn (bool $deferrable) => ! $deferrable,
                )),
            ));

            $later = $inCycle;
            foreach ($order as $id) {
                unset($later[$id]);
                $sorted[] = [$id, array_keys(array_filter(array_intersect_key($references[$id], $later)))];
            }
        }

        return $sorted;
    }
}
