<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\MongoDB;

use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\MongoDB\CollectionAdapter;
use Alcaeus\Storage\MongoDB\Connection;
use Alcaeus\Storage\MongoDB\MongoDBStorage;
use Alcaeus\Storage\Query;
use Alcaeus\Storage\Test\AdapterContractTestCase;
use Alcaeus\Storage\Test\Model\Author;
use MongoDB\Client;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

use function getenv;

/** Needs a server, named by the MONGODB_URI environment variable */
#[CoversClass(MongoDBStorage::class)]
#[CoversClass(CollectionAdapter::class)]
#[CoversClass(Connection::class)]
class CollectionAdapterTest extends AdapterContractTestCase
{
    private const DATABASE = 'alcaeus_storage_tests';

    private MongoDBStorage $mongo;

    protected function setUp(): void
    {
        $uri = getenv('MONGODB_URI');
        if ($uri === false || $uri === '') {
            self::markTestSkipped('MONGODB_URI is not set.');
        }

        $client = new Client($uri);
        $client->dropDatabase(self::DATABASE);
        $this->mongo = new MongoDBStorage($client, $this->usesTransactions());
    }

    protected function usesTransactions(): bool
    {
        return false;
    }

    protected function createAdapter(string $storeName, string $className): StorageAdapter
    {
        return $this->mongo->collection(self::DATABASE, $storeName);
    }

    public function testCollectionsShareTheFormat(): void
    {
        self::assertSame($this->mongo->format(), $this->createAdapter('authors', Author::class)->format());
    }

    public function testALimitOfZeroFindsNothing(): void
    {
        $adapter = $this->adapter();
        $adapter->insert('_id', (object) ['_id' => 'a']);

        self::assertSame([], [...$adapter->findBy(new Query(limit: 0))]);
    }

    public function testUpdatesRemoveFields(): void
    {
        $adapter = $this->adapter();
        $adapter->insert('_id', (object) ['_id' => 'a', 'note' => 'x']);
        $adapter->update('_id', 'a', new Changes([], ['note']), new stdClass());

        self::assertFalse($adapter->find('_id', 'a')?->has('note'));
    }

    private function adapter(): CollectionAdapter
    {
        return $this->mongo->collection(self::DATABASE, 'plain');
    }
}
