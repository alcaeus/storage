<?php

declare(strict_types=1);

namespace Alcaeus\Storage;

use Alcaeus\Metadata\Exception\Store\UnknownStore;
use Alcaeus\Metadata\MetadataRegistry;
use Alcaeus\Metadata\StoreMetadata;
use Alcaeus\Storage\Adapter\StorageAdapter;

/** Ties stores to the adapters that read and write them. Meant to live as long as the application */
final class Storage
{
    /** @var array<string, StorageAdapter> */
    private array $adapters = [];

    public function __construct(public readonly MetadataRegistry $registry = new MetadataRegistry())
    {
    }

    /** @param class-string $className */
    public function addStore(string $name, string $className, StorageAdapter $adapter): void
    {
        $this->registry->addStore(new StoreMetadata($name, $className, $adapter->format()));
        $this->adapters[$name] = $adapter;
    }

    public function getAdapter(string $storeName): StorageAdapter
    {
        return $this->adapters[$storeName] ?? throw new UnknownStore($storeName);
    }

    /** Returns a new manager, which knows no objects yet. Use one per unit of work, such as a request */
    public function createObjectManager(): ObjectManager
    {
        return new ObjectManager($this);
    }
}
