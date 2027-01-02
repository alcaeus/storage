<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\Rest;

use Alcaeus\Storage\Adapter\InMemoryQuery;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\NotWritable;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Rest\Call;
use Alcaeus\Storage\Rest\DefaultDialect;
use Alcaeus\Storage\Rest\Exception\RequestFailed;
use Alcaeus\Storage\Rest\Exception\UnexpectedResponse;
use Alcaeus\Storage\Rest\Page;
use Alcaeus\Storage\Rest\QueryParameters;
use Alcaeus\Storage\Rest\ReadOnlyResourceAdapter;
use Alcaeus\Storage\Rest\ResourceAdapter;
use Alcaeus\Storage\Rest\RestStorage;
use Alcaeus\Storage\Rest\Transport;
use Alcaeus\Storage\Storage;
use Alcaeus\Storage\Test\Model\Author;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use stdClass;

use function array_shift;

#[CoversClass(DefaultDialect::class)]
#[CoversClass(ReadOnlyResourceAdapter::class)]
#[CoversClass(ResourceAdapter::class)]
#[CoversClass(RestStorage::class)]
#[CoversClass(Transport::class)]
#[CoversClass(Call::class)]
#[CoversClass(Page::class)]
#[CoversClass(QueryParameters::class)]
#[CoversClass(RequestFailed::class)]
class DialectTest extends TestCase
{
    public function testQueryParameters(): void
    {
        $query = new QueryParameters(['name' => 'Ada Lovelace', 'active' => false, 'none' => null], 10);

        self::assertSame(
            'authors?name=Ada%20Lovelace&active=false',
            (new DefaultDialect())->findBy('authors', $query)->path,
        );
        self::assertSame('authors', (new DefaultDialect())->findBy('authors', new QueryParameters())->path);
    }

    public function testQueriesOfOtherAdaptersAreNotSupported(): void
    {
        $this->expectException(UnsupportedQuery::class);
        (new DefaultDialect())->findBy('authors', new InMemoryQuery());
    }

    #[TestWith([''])]
    #[TestWith(['.'])]
    #[TestWith(['..'])]
    public function testIdentifiersThatChangeTheUrl(string $identifier): void
    {
        $this->expectException(UnsupportedQuery::class);
        (new DefaultDialect())->find('authors', $identifier);
    }

    public function testBodiesOfWritesAreNotRead(): void
    {
        $storage = $this->storage($this->client(new Response(201, body: 'Created')));
        $manager = $storage->createObjectManager();
        $author = new Author('ada', 'Ada');
        $manager->persist('authors', $author);
        $manager->flush();

        self::assertSame($author, $manager->find('authors', 'ada'));
    }

    public function testRequests(): void
    {
        $dialect = new DefaultDialect();

        self::assertSame('authors/a%2Fb', $dialect->find('authors', 'a/b')->path);
        self::assertSame('DELETE', $dialect->delete('authors', 5)->method);

        $update = $dialect->update('authors', 5, new Changes(['name' => 'Ada'], ['mentor']), new stdClass());
        self::assertSame('PATCH', $update->method);
        self::assertEquals((object) ['name' => 'Ada', 'mentor' => null], $update->body);

        $this->expectException(UnsupportedQuery::class);
        $dialect->find('authors', new stdClass());
    }

    public function testHeadersAndBody(): void
    {
        $service = new FakeService();
        $factory = new Psr17Factory();
        $transport = new Transport($service, $factory, $factory, 'https://example.com/api');

        $transport->send(new Call('POST', 'authors', ['rating' => 1.0], ['X-Custom' => 'yes']));

        $request = $service->requests[0];
        self::assertSame('https://example.com/api/authors', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('yes', $request->getHeaderLine('X-Custom'));
        self::assertSame('{"rating":1.0}', (string) $request->getBody());
    }

    public function testErrors(): void
    {
        $storage = $this->storage($this->client(new Response(500)));

        $this->expectException(RequestFailed::class);
        $this->expectExceptionMessage('GET authors/ada failed with status 500.');
        $storage->createObjectManager()->find('authors', 'ada');
    }

    public function testUnexpectedBodies(): void
    {
        $storage = $this->storage($this->client(new Response(200, body: '{}')));

        $this->expectException(UnexpectedResponse::class);
        $storage->createObjectManager()->findBy('authors', new QueryParameters());
    }

    public function testMissingResources(): void
    {
        $storage = $this->storage($this->client(new Response(404), new Response(404)));
        $adapter = $storage->getAdapter('authors');
        self::assertInstanceOf(ResourceAdapter::class, $adapter);

        try {
            $adapter->findBy(new QueryParameters());
            self::fail('Expected an exception');
        } catch (UnexpectedResponse) {
        }

        $this->expectException(UnexpectedResponse::class);
        $adapter->insert('id', (object) ['id' => 'ada']);
    }

    public function testResourcesShareTheFormat(): void
    {
        $factory = new Psr17Factory();
        $rest = new RestStorage(new FakeService(), $factory, $factory, 'https://example.com');

        self::assertSame($rest->format(), $rest->readOnlyResource('authors')->format());
    }

    public function testPagesAreFollowed(): void
    {
        $dialect = new class extends DefaultDialect {
            public function page(Call $call, ResponseInterface $response, mixed $body): Page
            {
                $next = $response->getHeaderLine('X-Next');

                return new Page(parent::page($call, $response, $body)->records, $next === '' ? null : new Call('GET', $next));
            }
        };

        $client = $this->client(
            new Response(200, ['X-Next' => 'authors?page=2'], '[{"id":"ada","name":"Ada"}]'),
            new Response(200, [], '[{"id":"grace","name":"Grace"}]'),
        );

        self::assertCount(2, $this->storage($client, $dialect)->createObjectManager()->findBy('authors', new QueryParameters()));
    }

    public function testReadOnlyResources(): void
    {
        $factory = new Psr17Factory();
        $rest = new RestStorage(new FakeService(), $factory, $factory, 'https://example.com');
        $storage = new Storage();
        $storage->addStore('authors', Author::class, $rest->readOnlyResource('authors'));

        self::assertSame([], $storage->createObjectManager()->findBy('authors', new QueryParameters(maxRecords: 0)));

        $this->expectException(NotWritable::class);
        $storage->createObjectManager()->persist('authors', new Author('ada', 'Ada'));
    }

    private function storage(ClientInterface $client, DefaultDialect $dialect = new DefaultDialect()): Storage
    {
        $factory = new Psr17Factory();
        $rest = new RestStorage($client, $factory, $factory, 'https://example.com', $dialect);

        $storage = new Storage();
        $storage->addStore('authors', Author::class, $rest->resource('authors'));

        return $storage;
    }

    private function client(ResponseInterface ...$responses): ClientInterface
    {
        $client = $this->createStub(ClientInterface::class);
        $client->method('sendRequest')->willReturnCallback(
            static function (RequestInterface $request) use (&$responses): ResponseInterface {
                return array_shift($responses);
            },
        );

        return $client;
    }
}
