<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage;

use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Adapter\InMemoryQuery;
use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\ObjectManager;
use Alcaeus\Storage\Query;
use Alcaeus\Storage\ReferenceOrder;
use Alcaeus\Storage\StronglyConnectedComponents;
use Alcaeus\Storage\Test\AdapterContractTestCase;
use Alcaeus\Storage\Write;
use Alcaeus\Tests\Storage\Fixtures\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use SortDirection;
use stdClass;

use function array_map;

#[CoversClass(InMemoryAdapter::class)]
#[CoversClass(ObjectManager::class)]
#[CoversClass(ReferenceOrder::class)]
#[CoversClass(StronglyConnectedComponents::class)]
#[CoversClass(Changes::class)]
#[CoversClass(InMemoryQuery::class)]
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

        self::assertCount(2, [...$adapter->findBy(new InMemoryQuery(order: ['rank' => SortDirection::Ascending]))]);
    }

    public function testObjectsOutsideACycleWaitForIt(): void
    {
        $objects = [1 => new stdClass(), 2 => new stdClass(), 3 => new stdClass()];
        // The first object waits for the cycle between the other two, without being part of it
        $references = [1 => [2 => false], 2 => [3 => true], 3 => [2 => false]];
        $nodes = array_map(static fn () => new Node(1), $objects);

        self::assertSame(
            [[2, [3]], [3, []], [1, []]],
            ReferenceOrder::sort($nodes, $references, new MetadataRegistry()),
        );
    }

    public function testFindBy(): void
    {
        $this->createArticles();
        $manager = $this->createManager();

        self::assertSame(['a1'], $this->ids($manager->findBy('articles', new InMemoryQuery(['published' => true]))));
        self::assertSame(['a1', 'a3'], $this->ids($manager->findBy(
            'articles',
            new InMemoryQuery(['author' => 'ada'], ['id' => SortDirection::Ascending]),
        )));
        self::assertSame(
            ['a3', 'a2', 'a1'],
            $this->ids($manager->findBy('articles', new InMemoryQuery(
                order: ['views' => SortDirection::Descending, 'id' => SortDirection::Descending],
            ))),
        );
        self::assertSame(['a2'], $this->ids($manager->findBy(
            'articles',
            new InMemoryQuery(order: ['id' => SortDirection::Ascending], limit: 1, offset: 1),
        )));
        self::assertSame(['a2', 'a3'], $this->ids($manager->findBy(
            'articles',
            new InMemoryQuery(['summary' => null], ['id' => SortDirection::Ascending]),
        )));
        self::assertSame([], $manager->findBy('articles', new InMemoryQuery(['title' => 'Unknown'])));
    }

    public function testQueriesOfOtherAdaptersAreNotSupported(): void
    {
        $query = $this->createStub(Query::class);

        $this->expectException(UnsupportedQuery::class);
        new InMemoryAdapter()->findBy($query);
    }

    public function testUnsupportedQueriesSayWhy(): void
    {
        self::assertSame('The query is not supported: no ordering', new UnsupportedQuery('no ordering')->getMessage());
    }
}
