# alcaeus/storage

Part of the [storage monorepo](../../README.md).

Reads mapped objects through storage adapters and keeps track of their identity. Classes are mapped with
[`alcaeus/metadata`](../metadata/README.md).

## Usage

A `Storage` ties each store to an adapter, and lives as long as the application. An `ObjectManager` is short-lived, such
as one per request:

```php
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Storage;

$storage = new Storage();
$storage->addStore('users', User::class, new InMemoryAdapter([['id' => 'ada', 'name' => 'Ada']]));

$manager = $storage->createObjectManager();
$user = $manager->find('users', 'ada');
```

Only classes with an `#[Id]` can be managed.

- There is one object per store and identifier. `find()` returns an object the manager knows without reading it again.
- References are lazy objects that are loaded on first access. Accessing one without a record throws `ObjectNotFound`.
- `hydrate()` returns the object for a record that you read yourself, for example with a query of the database's client.

## Adapters

An adapter reads the records of one location and names the format that location uses. What it can do is declared by the
interfaces it implements.

| Interface        | Methods                               |
|------------------|---------------------------------------|
| `StorageAdapter` | `format()`                            |
| `Reader`         | `find($identifierField, $identifier)` |

`InMemoryAdapter` keeps records in memory, for tests.
