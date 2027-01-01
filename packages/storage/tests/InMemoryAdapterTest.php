<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage;

use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Direction;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\ObjectManager;
use Alcaeus\Storage\Query;
use Alcaeus\Storage\ReferenceOrder;
use Alcaeus\Storage\Test\AdapterContractTestCase;
use Alcaeus\Storage\Write;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

#[CoversClass(InMemoryAdapter::class)]
#[CoversClass(ObjectManager::class)]
#[CoversClass(ReferenceOrder::class)]
#[CoversClass(Changes::class)]
#[CoversClass(Query::class)]
#[CoversClass(Write::class)]
#[CoversClass(RecordNotFound::class)]
#[CoversClass(UnsupportedQuery::class)]
class InMemoryAdapterTest extends AdapterContractTestCase
{
    protected function createAdapter(string $storeName, string $className): StorageAdapter
    {
        return new InMemoryAdapter();
    }

    public function testUpdatesRemoveFields(): void
    {
        $adapter = new InMemoryAdapter([['id' => 'a', 'title' => 'Draft', 'note' => 'x']]);
        $adapter->update('id', 'a', new Changes(['title' => 'Final'], ['note']), new stdClass());

        self::assertEquals((object) ['id' => 'a', 'title' => 'Final'], $adapter->find('id', 'a'));
    }

    public function testRecordsThatSortAlikeAreAllReturned(): void
    {
        $adapter = new InMemoryAdapter();
        $adapter->insert('id', (object) ['id' => 'a', 'rank' => 1]);
        $adapter->insert('id', (object) ['id' => 'b', 'rank' => 1]);

        self::assertCount(2, [...$adapter->findBy(new Query(order: ['rank' => Direction::Ascending]))]);
    }

    public function testObjectsOutsideACycleWaitForIt(): void
    {
        $objects = [1 => new stdClass(), 2 => new stdClass(), 3 => new stdClass()];
        // The first object waits for the cycle between the other two, without being part of it
        $references = [1 => [2 => false], 2 => [3 => true], 3 => [2 => false]];

        self::assertSame(
            [[2, [3]], [1, []], [3, []]],
            ReferenceOrder::sort($objects, $references),
        );
    }

    public function testUnsupportedQueriesSayWhy(): void
    {
        self::assertSame('The query is not supported: no ordering', new UnsupportedQuery('no ordering')->getMessage());
    }
}
