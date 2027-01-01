# alcaeus/storage-rest

Part of the [storage monorepo](../../README.md).

The adapter for [`alcaeus/storage`](../storage/README.md) for REST services that speak JSON. This is not the
[JSON:API](https://jsonapi.org) specification.

It is built on PSR-18 and PSR-17, so the application brings the HTTP client, and adds authentication there. Installing
the monorepo does not add one:

```bash
composer require symfony/http-client nyholm/psr7
```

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
| `findBy()`           | `GET /{resource}?name=Ada&sort=name,-id&limit=10&offset=20` | An array of records |
| New object           | `POST /{resource}`                | Any success status                        |
| Changed object       | `PATCH /{resource}/{identifier}`, with the changed fields | Any `2xx`, or `404` |
| Removed object       | `DELETE /{resource}/{identifier}` | Any `2xx`, or `404`                       |

Queries for `null`, or for values that are not scalars, cannot be expressed and throw `UnsupportedQuery`.

Services differ, so the `Dialect` decides URLs, methods, the response envelope, pagination and the query parameters. Extend `DefaultDialect` to change some of it, and pass it to `RestStorage`.
