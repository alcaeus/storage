# alcaeus/storage-rest

Part of the [storage monorepo](../../README.md).

The adapter for [`alcaeus/storage`](../storage/README.md) for REST services that speak JSON. This is not the
[JSON:API](https://jsonapi.org) specification.

It is built on PSR-18 and PSR-17, so the application brings the HTTP client, and adds authentication there.

## Installation

The packages are not published on Packagist yet. [Install the monorepo](../../README.md#installation), which does not
add an HTTP client:

```bash
composer require symfony/http-client nyholm/psr7
```

## The packages

| Package | What it does |
|---|---|
| [`alcaeus/metadata`](../metadata/README.md) | Maps classes: attributes, codecs and formats for BSON and JSON |
| [`alcaeus/storage`](../storage/README.md) | Reads and writes mapped objects: the object manager, adapter interfaces and an in-memory adapter |
| [`alcaeus/storage-mongodb`](../storage-mongodb/README.md) | Adapter for MongoDB |
| [`alcaeus/storage-dbal`](../storage-dbal/README.md) | Adapter for SQL databases, using Doctrine DBAL |
| **`alcaeus/storage-rest`** (this package) | Adapter for REST services speaking JSON |

The [documentation](../../docs/README.md) shows how to use them together.

## Usage

```php
use Alcaeus\Storage\Rest\RestStorage;
use Alcaeus\Storage\Storage;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\Psr18Client;

$factory = new Psr17Factory();
$api = new RestStorage(new Psr18Client(), $factory, $factory, 'https://example.com/api');

$storage = new Storage();
$storage->addStore('tags', Tag::class, $api->resource('tags'));
$storage->addStore('countries', Country::class, $api->readOnlyResource('countries'));
```

Objects are stored with `JsonFormat`. There are no transactions, so a failed flush leaves earlier requests applied.

## Conventions

`DefaultDialect` expects this of a service:

| Operation            | Request                           | Response                                  |
|----------------------|-----------------------------------|-------------------------------------------|
| `find()`             | `GET /{resource}/{identifier}`    | The record, or `404`                      |
| `findBy()`           | `GET /{resource}?name=Ada&sort=name` | An array of records |
| New object           | `POST /{resource}`                | Any success status                        |
| Changed object       | `PATCH /{resource}/{identifier}`, with the changed fields | Any `2xx`, or `404` |
| Removed object       | `DELETE /{resource}/{identifier}` | Any `2xx`, or `404`                       |

`findBy()` takes `QueryParameters`, which are sent as they are. What they mean is up to the service:

```php
$tags = $manager->findBy('tags', new QueryParameters(['name' => 'Ada', 'sort' => 'name'], maxRecords: 10));
```

`maxRecords` stops following pages once there are enough records, and is not sent.

Bodies are only read for `find()` and `findBy()`, so a service may answer a write with anything. The identifiers `.`,
`..` and an empty string cannot be part of a URL, and throw `UnsupportedQuery`.

Services differ, so the `Dialect` decides URLs, methods, the response envelope, pagination and the query parameters. Extend `DefaultDialect` to change some of it, and pass it to `RestStorage`.
