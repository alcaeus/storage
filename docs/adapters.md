# Adapters and queries

| Adapter   | Package                                                    | Writes in transactions             |
|-----------|------------------------------------------------------------|------------------------------------|
| In memory | [`alcaeus/storage`](../packages/storage/README.md)         | Yes                                |
| MongoDB   | [`alcaeus/storage-mongodb`](../packages/storage-mongodb/README.md) | If switched on, on a replica set |
| SQL       | [`alcaeus/storage-dbal`](../packages/storage-dbal/README.md)       | Yes                                |
| REST      | [`alcaeus/storage-rest`](../packages/storage-rest/README.md)       | No                                 |

Each store has its own adapter, so one application can use several:

```php
use Alcaeus\Storage\DBAL\DbalStorage;
use Alcaeus\Storage\MongoDB\MongoDBStorage;
use Alcaeus\Storage\Storage;
use Doctrine\DBAL\DriverManager;
use MongoDB\Client;

$mongo = new MongoDBStorage(new Client('mongodb://localhost'));
$sql = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => 'app.db']));

$storage = new Storage();
$storage->addStore('users', User::class, $sql->table('users'));
$storage->addStore('posts', Post::class, $mongo->collection('app', 'posts'));
```

## Queries

There is no query language of its own. `findBy()` takes a query of the store's adapter, which uses the names and values
as they are stored: `_id` in MongoDB, column names in SQL. Passing the query of another adapter throws
`UnsupportedQuery`.

### In memory

Equal values, an order, a limit and an offset:

```php
use Alcaeus\Storage\Adapter\InMemoryQuery;

$posts = $manager->findBy('posts', new InMemoryQuery(
    criteria: ['author' => 'ada'],
    order: ['title' => SortDirection::Ascending],
    limit: 10,
));
```

### MongoDB

A filter and the options of a find:

```php
use Alcaeus\Storage\MongoDB\FindQuery;

$posts = $manager->findBy('posts', new FindQuery(['author' => 'ada'], ['sort' => ['title' => 1], 'limit' => 10]));
```

A filter may use operators, so do not build one from input that could add its own.

### SQL

A closure that adds to a DBAL `QueryBuilder`. The table of the store has the alias `t`. Pass values as parameters:

```php
use Alcaeus\Storage\DBAL\SelectQuery;
use Doctrine\DBAL\Query\QueryBuilder;

$posts = $manager->findBy('posts', new SelectQuery(
    static fn (QueryBuilder $builder) => $builder
        ->where($builder->expr()->eq('t.author', $builder->createNamedParameter('ada')))
        ->orderBy('t.title')
        ->setMaxResults(10),
));
```

Create the tables yourself. The columns are listed in the [package README](../packages/storage-dbal/README.md#columns).

### REST

Query parameters, which the service interprets:

```php
use Alcaeus\Storage\Rest\QueryParameters;

$posts = $manager->findBy('posts', new QueryParameters(['author' => 'ada', 'sort' => 'title'], maxRecords: 10));
```

## Services that work differently

A `Dialect` says how to talk to a service. Extend `DefaultDialect` and change what differs. This one is for a service
that answers `{"data": …}`, and links further pages in `next` as a path below the base URI:

```php
use Alcaeus\Storage\Rest\Call;
use Alcaeus\Storage\Rest\DefaultDialect;
use Alcaeus\Storage\Rest\Page;
use Psr\Http\Message\ResponseInterface;

class EnvelopeDialect extends DefaultDialect
{
    public function record(mixed $body): stdClass
    {
        return parent::record($body->data ?? null);
    }

    public function page(Call $call, ResponseInterface $response, mixed $body): Page
    {
        return new Page(
            array_map(parent::record(...), $body->data),
            isset($body->next) ? new Call('GET', $body->next) : null,
        );
    }
}
```

Pass it as the last argument of `RestStorage`.

## Read-only stores

An adapter that cannot write makes its store read-only, and `persist()` or a change to one of its objects fails with
`NotWritable`. Use `view()` of `DbalStorage`, or `readOnlyResource()` of `RestStorage`.
