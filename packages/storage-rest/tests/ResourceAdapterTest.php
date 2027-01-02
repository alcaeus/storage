<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Rest;

use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\Rest\DefaultDialect;
use Alcaeus\Storage\Rest\QueryParameters;
use Alcaeus\Storage\Rest\ReadOnlyResourceAdapter;
use Alcaeus\Storage\Rest\ResourceAdapter;
use Alcaeus\Storage\Rest\RestStorage;
use Alcaeus\Storage\Rest\Transport;
use Alcaeus\Storage\Test\AdapterContractTestCase;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(QueryParameters::class)]
#[CoversClass(RestStorage::class)]
#[CoversClass(ResourceAdapter::class)]
#[CoversClass(ReadOnlyResourceAdapter::class)]
#[CoversClass(DefaultDialect::class)]
#[CoversClass(Transport::class)]
class ResourceAdapterTest extends AdapterContractTestCase
{
    private RestStorage $rest;

    protected function setUp(): void
    {
        $factory = new Psr17Factory();
        $this->rest = new RestStorage(new FakeService(), $factory, $factory, 'https://example.com/');
    }

    protected function createAdapter(string $storeName, string $className): StorageAdapter
    {
        return $this->rest->resource($storeName);
    }

    public function testFindBy(): void
    {
        $this->createArticles();

        self::assertSame(['a3', 'a1'], $this->ids($this->createManager()->findBy(
            'articles',
            new QueryParameters(['author' => 'ada', 'sort' => '-id']),
        )));
    }
}
