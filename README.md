# Alcaeus Storage

[![Tests](https://github.com/alcaeus/storage/actions/workflows/tests.yml/badge.svg)](https://github.com/alcaeus/storage/actions/workflows/tests.yml)
[![PHPStan](https://github.com/alcaeus/storage/actions/workflows/phpstan.yml/badge.svg)](https://github.com/alcaeus/storage/actions/workflows/phpstan.yml)
[![phpcs](https://github.com/alcaeus/storage/actions/workflows/phpcs.yml/badge.svg)](https://github.com/alcaeus/storage/actions/workflows/phpcs.yml)

> **⚠️ EXPERIMENTAL LIBRARY**
> These libraries are experimental and not yet ready for production use. The APIs may change significantly between
> versions. Use at your own risk.

Libraries to map PHP objects to storage, and to read and write them. Classes are mapped with attributes and know
nothing about where they are stored, so the same class can live in MongoDB, a SQL table or a REST service, and objects
in one can refer to objects in another.

```php
use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Storage;

#[MappedObject]
class User
{
    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field]
        public string $name,
    ) {
    }
}

$storage = new Storage();
$storage->addStore('users', User::class, new InMemoryAdapter());

$manager = $storage->createObjectManager();
$manager->persist('users', new User('ada', 'Ada'));
$manager->flush();

$user = $storage->createObjectManager()->find('users', 'ada');
```

## Documentation

- [Getting started](docs/getting-started.md)
- [Mapping classes](docs/mapping.md)
- [Working with objects](docs/objects.md)
- [Adapters and queries](docs/adapters.md)
- [References between stores](docs/references-between-stores.md)
- [Writing an adapter](docs/custom-adapters.md)

## Packages

| Package | Description |
|---|---|
| [`alcaeus/metadata`](packages/metadata/README.md) | Maps classes: attributes, codecs and formats for BSON and JSON |
| [`alcaeus/storage`](packages/storage/README.md) | Reads and writes mapped objects through storage adapters, with an in-memory adapter |
| [`alcaeus/storage-mongodb`](packages/storage-mongodb/README.md) | MongoDB adapter |
| [`alcaeus/storage-dbal`](packages/storage-dbal/README.md) | SQL adapter, using Doctrine DBAL |
| [`alcaeus/storage-rest`](packages/storage-rest/README.md) | Adapter for REST services speaking JSON |

## Installation

The packages are not published on Packagist yet, so Composer needs to be told where to find them:

```bash
composer config repositories.alcaeus-storage vcs https://github.com/alcaeus/storage
```

```bash
composer require alcaeus/storage-monorepo:dev-main alcaeus/graph:@dev
```

This installs all packages. Dependencies that only some of them need are not installed with it; the README of each package
names them.

## Development

Each package is in its own directory below `packages`, with its own `composer.json`. The root `composer.json` installs
all of them together:

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/phpcs
```

The tests of the MongoDB adapter are skipped unless `MONGODB_URI` names a server. Testing transactions needs a replica
set. The tests of the SQL adapter use SQLite in memory, unless `DATABASE_URL` names another database.

To check that a package declares all its dependencies, install and test it on its own:

```bash
bash bin/check-package metadata
```

## License

This project is licensed under the MIT License.

## Contributing

These are experimental libraries. Contributions are welcome, but please note that the APIs may change significantly
between versions.
