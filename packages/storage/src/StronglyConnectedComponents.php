<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Closure;

use function array_key_last;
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

    /**
     * Searches depth first with a stack of its own, as a long chain of nodes would exceed what recursion allows
     *
     * @param TNode $start
     */
    private function visit(int|string $start): void
    {
        $path = [$this->open($start)];

        while ($path !== []) {
            $current = array_key_last($path);
            [$node, $targets, $next] = $path[$current];

            if ($next < count($targets)) {
                $path[$current][2] = $next + 1;
                $target = $targets[$next];

                if (! isset($this->index[$target])) {
                    $path[] = $this->open($target);
                } elseif (isset($this->onStack[$target])) {
                    $this->low[$node] = min($this->low[$node], $this->index[$target]);
                }

                continue;
            }

            array_pop($path);
            $this->close($node);

            if ($path === []) {
                continue;
            }

            $parent = $path[array_key_last($path)][0];
            $this->low[$parent] = min($this->low[$parent], $this->low[$node]);
        }
    }

    /**
     * @param TNode $node
     *
     * @return array{TNode, list<TNode>, int} The node, the nodes it has edges to, and how many of them were followed
     */
    private function open(int|string $node): array
    {
        $this->index[$node] = $this->low[$node] = count($this->index);
        $this->stack[] = $node;
        $this->onStack[$node] = true;

        return [$node, ($this->edges)($node), 0];
    }

    /** @param TNode $node All its edges have been followed */
    private function close(int|string $node): void
    {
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
