<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Closure;

use function array_map;
use function array_pop;
use function assert;
use function count;
use function min;
use function usort;

/**
 * Finds the strongly connected components of a graph with Tarjan's algorithm. A component comes after the ones it has
 * edges to. Its nodes are in the order their depth-first search finished
 *
 * @internal
 *
 * @template TNode of array-key
 */
final class StronglyConnectedComponents
{
    /** @var array<TNode, int> */
    private array $index = [];

    /** @var array<TNode, int> The earliest node on the stack that each node can reach */
    private array $low = [];

    /** @var array<TNode, true> */
    private array $onStack = [];

    /** @var list<TNode> */
    private array $stack = [];

    /** @var array<TNode, int> */
    private array $finished = [];

    /** @var list<non-empty-list<TNode>> */
    private array $components = [];

    /** @param Closure(TNode): list<TNode> $edges */
    private function __construct(private readonly Closure $edges)
    {
    }

    /**
     * @param list<T>             $nodes The nodes to start at, in the preferred order
     * @param Closure(T): list<T> $edges
     *
     * @return list<non-empty-list<T>>
     *
     * @template T of array-key
     */
    public static function find(array $nodes, Closure $edges): array
    {
        $search = new self($edges);
        foreach ($nodes as $node) {
            if (isset($search->index[$node])) {
                continue;
            }

            $search->visit($node);
        }

        return $search->components;
    }

    /** @param TNode $node */
    private function visit(int|string $node): void
    {
        $this->index[$node] = $this->low[$node] = count($this->index);
        $this->stack[] = $node;
        $this->onStack[$node] = true;

        foreach (($this->edges)($node) as $target) {
            if (! isset($this->index[$target])) {
                $this->visit($target);
                $this->low[$node] = min($this->low[$node], $this->low[$target]);
            } elseif (isset($this->onStack[$target])) {
                $this->low[$node] = min($this->low[$node], $this->index[$target]);
            }
        }

        $this->finished[$node] = count($this->finished);
        if ($this->low[$node] !== $this->index[$node]) {
            return;
        }

        $members = [];
        do {
            $member = array_pop($this->stack);
            assert($member !== null, 'The node is on the stack');
            unset($this->onStack[$member]);
            $members[] = [$this->finished[$member], $member];
        } while ($member !== $node);

        usort($members, static fn (array $a, array $b) => $a[0] <=> $b[0]);
        $this->components[] = array_map(static fn (array $entry) => $entry[1], $members);
    }
}
