<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\MongoDB;

use Alcaeus\Storage\MongoDB\CollectionAdapter;
use Alcaeus\Storage\MongoDB\Connection;
use Alcaeus\Storage\MongoDB\FindQuery;
use Alcaeus\Storage\MongoDB\MongoDBStorage;
use Alcaeus\Storage\MongoDB\TransactionalCollectionAdapter;
use Alcaeus\Storage\Test\Model\Author;
use PHPUnit\Framework\Attributes\CoversClass;

/** The same with transactions, which needs a replica set */
#[CoversClass(MongoDBStorage::class)]
#[CoversClass(CollectionAdapter::class)]
#[CoversClass(TransactionalCollectionAdapter::class)]
#[CoversClass(Connection::class)]
#[CoversClass(FindQuery::class)]
class TransactionalCollectionAdapterTest extends CollectionAdapterTest
{
    protected function usesTransactions(): bool
    {
        return true;
    }

    public function testNestedTransactionsJoinTheOuterOne(): void
    {
        $adapter = $this->createAdapter('authors', Author::class);
        self::assertInstanceOf(TransactionalCollectionAdapter::class, $adapter);

        $adapter->transactional(static function () use ($adapter): void {
            $adapter->transactional(static fn () => $adapter->insert('_id', (object) ['_id' => 'a']));
        });

        self::assertNotNull($adapter->find('_id', 'a'));
    }
}
