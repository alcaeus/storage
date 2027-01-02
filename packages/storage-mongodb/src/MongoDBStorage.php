<?php

declare(strict_types=1);

namespace Alcaeus\Storage\MongoDB;

use Alcaeus\Metadata\MongoDB\MongoDBFormat;
use MongoDB\Client;

/** The collections of one client, which share its transactions */
final readonly class MongoDBStorage
{
    private Connection $connection;

    private MongoDBFormat $format;

    /** @param bool $transactions Whether to write in transactions, which needs a replica set or a sharded cluster */
    public function __construct(Client $client, private bool $transactions = false)
    {
        $this->connection = new Connection($client);
        $this->format = new MongoDBFormat();
    }

    /** The format of all collections, to register codecs with */
    public function format(): MongoDBFormat
    {
        return $this->format;
    }

    public function collection(string $databaseName, string $collectionName): CollectionAdapter
    {
        $collection = $this->connection->client->getCollection($databaseName, $collectionName);

        return $this->transactions
            ? new TransactionalCollectionAdapter($collection, $this->connection, $this->format)
            : new CollectionAdapter($collection, $this->connection, $this->format);
    }
}
