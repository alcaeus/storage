# alcaeus/storage-dbal

Part of the [storage monorepo](../../README.md).

The SQL adapter for [`alcaeus/storage`](../storage/README.md), using [Doctrine DBAL](https://github.com/doctrine/dbal)
without the ORM.

## Installation

The packages are not published on Packagist yet. [Install the monorepo](../../README.md#installation), which does not
add DBAL:

```bash
composer require doctrine/dbal
```

## The packages

| Package | What it does |
|---|---|
| [`alcaeus/metadata`](../metadata/README.md) | Maps classes: attributes, codecs and formats for BSON and JSON |
| [`alcaeus/storage`](../storage/README.md) | Reads and writes mapped objects: the object manager, adapter interfaces and an in-memory adapter |
| [`alcaeus/storage-mongodb`](../storage-mongodb/README.md) | Adapter for MongoDB |
| **`alcaeus/storage-dbal`** (this package) | Adapter for SQL databases, using Doctrine DBAL |
| [`alcaeus/storage-rest`](../storage-rest/README.md) | Adapter for REST services speaking JSON |

The [documentation](../../docs/README.md) shows how to use them together.

## Usage

```php
use Alcaeus\Storage\DBAL\DbalStorage;
use Alcaeus\Storage\Storage;
use Doctrine\DBAL\DriverManager;

$sql = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => 'app.db']));

$storage = new Storage();
$storage->addStore('posts', Post::class, $sql->table('posts'));
$storage->addStore('statistics', PostStatistics::class, $sql->view('post_statistics'));
```

A table is read and written, a view only read. All tables of a connection share its transactions. The schema is yours to
create.

- Each field is a column with the name of the field. Names are quoted, so PostgreSQL needs the columns of mixed-case
  fields to be created quoted as well.
- The application assigns identifiers. Tables with composite keys cannot be mapped.
- `findBy()` takes a `SelectQuery`, which gets a DBAL `QueryBuilder` that selects all columns of the table:

  ```php
  $posts = $manager->findBy('posts', new SelectQuery(
      static fn (QueryBuilder $builder) => $builder
          ->where($builder->expr()->eq('author', $builder->createNamedParameter('ada')))
          ->orderBy('title'),
  ));
  ```

  The table has the alias `t` (`SelectQuery::ALIAS`), and only its columns are selected, so that it can be joined:

  ```php
  $posts = $manager->findBy('posts', new SelectQuery(
      static fn (QueryBuilder $builder) => $builder
          ->innerJoin(SelectQuery::ALIAS, 'users', 'u', 'u.id = t.author')
          ->where($builder->expr()->eq('u.name', $builder->createNamedParameter('Ada'))),
  ));
  ```

  Names and values are those of the columns. Rows that you read with DBAL yourself can be passed to
  `ObjectManager::hydrate()`.

## Columns

`SqlFormat` stores the values like this:

| PHP type                          | Column                                                                     |
|-----------------------------------|----------------------------------------------------------------------------|
| `bool`, `int`, `float`, `string`  | The matching type                                                          |
| Backed enum                       | Backing value                                                              |
| `DateTimeInterface`               | The format of the platform, in UTC. The offset is lost, and on most platforms the microseconds |
| `Uuid`, `ObjectId`                | String                                                                     |
| Embedded objects, lists, maps     | JSON, as `JsonFormat` stores them                                          |
| `#[Reference]`                    | The identifier, such as in a foreign key column                            |
| List of references                | JSON. Join tables are not supported                                        |

Register codecs of your own with `$sql->format()->register()`.
