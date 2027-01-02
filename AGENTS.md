# AGENTS.md

Guidance for agents working on the storage monorepo, experimental libraries to map PHP objects to storage and to read and
write them. See the [README](README.md) for the packages, and [the plan](docs/storage-plan.md) for the design.

## Commands

Requires PHP 8.4 or higher. Development also needs `ext-mongodb`. CI runs the tests on 8.4, 8.5 and 8.6, and on 8.4 with the lowest
dependencies.

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/phpcs
vendor/bin/phpcbf
bash bin/check-package metadata
```

Run the tests, PHPStan (level 10) and phpcs (Doctrine coding standard) before opening a pull request. A MongoDB server is
only needed for the tests of the MongoDB adapter, which are skipped without `MONGODB_URI`.

## Layout

Each package is in `packages/<name>`, with its own `composer.json`, `phpunit.xml.dist`, `src` and `tests`. The root
`composer.json` (`alcaeus/storage-monorepo`) installs all of them and `replace`s them.

`packages/metadata` (`alcaeus/metadata`, namespace `Alcaeus\Metadata`):

- `src/Attribute`: `#[MappedObject]`, `#[Field]`, `#[Id]` and `#[Reference]`, which build the metadata
- `src/Loader`: the `Loader` interface and `AttributeLoader`
- `src/Codec`: the `Codec` interface and the codecs that all formats share
- `src/Format`: the `Format` interface, and `BaseFormat`, which picks codecs for types
- `src/MongoDB`: the BSON format and its codecs
- `src/Json`: the JSON format and its codecs
- `src/Type`: type descriptions that `symfony/type-info` does not have, such as references
- `src/Reference`: the `ReferenceResolver` interface and the default resolver
- `src/MetadataRegistry.php`: loads metadata, holds the stores and links classes in a graph
- `tests`: PHPUnit tests mirroring `src`, with fixtures in `Fixtures` directories

`packages/storage` (`alcaeus/storage`, namespace `Alcaeus\Storage`):

- `src/Storage.php`: ties stores to adapters
- `src/ObjectManager.php`: identity map, change tracking and flushing. The `ReferenceResolver` of the mapping
- `src/ReferenceOrder.php`: orders writes so that referenced objects come first, and breaks cycles
- `src/Test`: the contract tests that every adapter has to pass
- `src/Adapter`: the adapter interfaces and `InMemoryAdapter`. Adapters never see objects or property names

`packages/storage-mongodb` (`alcaeus/storage-mongodb`, namespace `Alcaeus\Storage\MongoDB`) is the MongoDB adapter.
Its tests are skipped unless `MONGODB_URI` is set.

`packages/storage-dbal` (`alcaeus/storage-dbal`, namespace `Alcaeus\Storage\DBAL`) is the SQL adapter and `SqlFormat`.
Its tests run on SQLite, or on the database that `DATABASE_URL` names.

`packages/storage-rest` (`alcaeus/storage-rest`, namespace `Alcaeus\Storage\Rest`) is the adapter for REST services.
What differs between services belongs in the `Dialect`. Its tests run against a fake PSR-18 client.

A dependency belongs in the `composer.json` of the package that uses it, and also in the root `composer.json`:
requirements of a single adapter only as `require-dev` and `suggest` there. A new package also needs an entry in the
root `replace`, `autoload` and `autoload-dev`, in `phpstan.neon`, and in the `package` job of the tests workflow.

## Conventions

- Metadata loading must stay lazy, so that classes can reference themselves or each other. Reading
  `ObjectMetadata::$className` must not load the metadata, and `Loader::isMapped()` must be cheap.
- In `packages/metadata`, only `src/MongoDB` may use `ext-mongodb` or `mongodb/mongodb`, which are optional.
  `packages/storage` must not use them.
- Tests of `alcaeus/metadata` that need MongoDB go in `tests/MongoDB`. CI runs all others without it, so they use `JsonFormat`.
- Metadata describes types and never names a codec or a format. Only `StoreMetadata` and formats do.
- The registry walks the types of the fields to connect classes, so a new wrapping type has to be handled there.
- Loading referenced objects and tracking their identity belong to the `ReferenceResolver` implementation, not to this
  library. Encoding a reference must not load the referenced object.
- A new property type needs a `Codec` implementation, a mapping in the formats, tests for both, and a row in the types
  table of the package README.
- Keep `// phpcs:disable` and `// phpcs:enable` comments around property hooks, as in `packages/metadata/src/ObjectMetadata.php`.
- Import functions with `use function` statements at the top of the file.
- Tests require coverage metadata such as `#[CoversClass]`, and new ones use the `Alcaeus\Tests\Metadata` namespace.
