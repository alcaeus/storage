# Storage component

Status: proposed

## Goal

A storage layer on top of the mapping: it reads and writes objects, keeps track of their identity, and leaves the actual
input and output to adapters. The first adapters are MongoDB, SQL through Doctrine DBAL, and a JSON web service.

This answers open question 1 of [the database-agnostic plan](database-agnostic-plan.md): the mapping still does no input
or output, but a component next to it does.

## Assumptions to confirm

| Assumption | Alternative |
|---|---|
| "JSON API" is a plain REST service that speaks JSON | The [JSON:API](https://jsonapi.org) specification. It keeps references in `relationships`, so it needs its own format as well as its own adapter |
| Unit of work: `persist()`, `remove()`, `flush()`, with change tracking | Write immediately on `save()` and `delete()`. Much less code, but no ordering or change tracking |
| Lives in this repository and package, with optional dependencies | A separate `alcaeus/storage` package |
| "Depending on capabilities" means that each adapter declares what it can do | SQL support only as far as DBAL covers it portably, which the design below also does |

## Concepts

| Concept | Meaning |
|---|---|
| `Storage` | Long-lived: ties each store to an adapter and a location. Shares one `MetadataRegistry` |
| `ObjectManager` | Short-lived: identity map and unit of work. Implements `ReferenceResolver` |
| `StorageAdapter` | Reads and writes records for one kind of backend. Knows nothing about objects |

```php
$storage = new Storage($registry);
$storage->addStore('users', User::class, $mongo->collection('app', 'users'));
$storage->addStore('posts', Post::class, $sql->table('posts'));
$storage->addStore('tags', Tag::class, $api->resource('/tags'));

$manager = $storage->createObjectManager();

$post = new Post(title: 'Hello', author: $manager->find('users', $userId));
$manager->persist('posts', $post);
$manager->flush();
```

The location supplies the format (`MongoDBFormat`, `SqlFormat`, `JsonFormat`), and `Storage` adds the `StoreMetadata` to
the registry.

## Adapters

Adapters declare capabilities through interfaces, so that a view or a read-only service is a valid store. An operation
the adapter does not support fails in `persist()` or `remove()`, not halfway through a flush.

| Interface | Methods |
|---|---|
| `Reader` | `find(identifier)`, `findBy(query)` |
| `Writer` | `insert(record)`, `update(identifier, changes, record)`, `delete(identifier)` |
| `Transactional` | `transactional(Closure)` |

- `insert()` returns the identifier if the backend generated it.
- `update()` gets both the changed fields and the whole record, and uses what it needs: `$set` and `$unset` in MongoDB,
  changed columns in SQL, `PATCH` or `PUT` over HTTP.
- `update()` and `delete()` fail if nothing matched.

## Object manager

### Identity

- One object per store and identifier. The key is built from the encoded identifier, so that `ObjectId` and `Uuid` work.
- An object belongs to exactly one store. Persisting it in a second one fails.
- `find()` returns the managed object without reading. `findBy()` reads, but returns managed objects unchanged.
- `getReference()` creates a lazy ghost that is loaded through the adapter on first access, and fails with
  `ObjectNotFound` if there is no record.

### Change tracking

- After hydrating, the manager keeps a snapshot of the encoded fields, not of the stored record. Loose decoding would
  otherwise make unchanged objects look changed.
- `flush()` encodes again and compares field by field using `serialize()`. This also catches changes inside mutable
  embedded objects.
- Only changed fields are written, so that fields the class does not map survive an update.
- Ghosts that were never loaded are skipped.
- Taking the snapshot loads embedded lazy objects. That is acceptable for now.

### Flushing

- Inserts are ordered so that referenced objects come first, which generated identifiers and foreign keys need. Then
  updates, then deletes in reverse order.
- A cycle of new objects is inserted with the reference empty and updated afterwards, if identifiers are generated and
  the reference is nullable. Otherwise it fails.
- A reference to a new object that was not persisted fails. Nothing cascades.
- Adjacent writes to the same transactional adapter run in one transaction. **A flush across adapters is not atomic.**
  The error says what was written.
- After a failed flush the manager is closed and has to be discarded. Identifiers set on objects cannot be taken back,
  as properties may be readonly.

## Changes to the mapping

These come first, as the component cannot be built without them.

| Today | Problem | Change |
|---|---|---|
| The `ReferenceResolver` is a property of `MetadataRegistry` | Each manager needs its own identity map, but all should share metadata. The manager and the registry would also depend on each other | Pass the resolver when building a codec: `getCodec($store, $resolver)`, carried through `Format::codecFor()` |
| `decode()` creates a new ghost and sets the identifier itself | The manager has to look up the identifier before creating an object | Add `decodeIdentifier($record)` to `HydratingCodec` |
| `encode()` returns a whole record, and reads every property | No per-field comparison. It throws for a generated identifier, or for a field missing in the stored record | Add `encodeFields($object)`, which skips uninitialized properties |
| Only `ObjectCodec` knows that the identifier is `_id` | Queries and updates need the stored name of a property | Expose `storedFieldName($property)` |

Changing `Format::codecFor()` breaks the interface, which is fine while the library is unpublished.

## Identifiers

- Application-assigned (`ObjectId`, `Uuid`, natural keys) works everywhere.
- Backend-generated (auto-increment, `POST` to a service) is marked with `#[Id(generated: true)]`.
- Composite identifiers stay out of scope. SQL tables with composite keys cannot be mapped yet.

## Queries

`findBy()` takes equality criteria on properties, plus order, limit and offset. Values are encoded with the codec of the
field. An adapter that cannot express part of a query throws; it never filters in memory.

Anything else uses the adapter: a filter document, a `QueryBuilder`, or query parameters. The resulting records are
passed to `ObjectManager::hydrate($store, $record)` and join the identity map.

## The adapters

### MongoDB

- A thin layer over `MongoDB\Collection`, using raw BSON documents and no collection codec.
- Transactions need a replica set, so they are switched on explicitly.
- Identifiers are application-assigned; the adapter can generate `ObjectId`s.

### SQL

Uses `doctrine/dbal` 4, without the ORM.

| DBAL provides | The adapter has to handle |
|---|---|
| `insert()`, `update()`, `delete()` with quoting left to the caller | Quoting table and column names |
| `QueryBuilder`, including limit and offset per platform | Building criteria, and `IS NULL` |
| `transactional()`, with savepoints | Nothing |
| `lastInsertId()` | One generated integer key per table. Other generators are not supported at first |
| No portable upsert or `RETURNING` | Not needed: the manager knows whether to insert or update |

`SqlFormat` is new:

| PHP type | Column |
|---|---|
| Scalars, backed enums | The matching column type. Parameters are bound by PHP type, so that `false` works |
| `DateTimeInterface` | Platform format, converted to UTC. The offset is lost |
| `Uuid`, `ObjectId` | String |
| Embedded objects, lists, maps | One JSON column, encoded with the JSON codecs |
| `#[Reference]` | Foreign key column |
| List of references | JSON column. Join tables are out of scope |

Out of scope: schema generation and migrations, joins, and optimistic locking.

### JSON web service

- Built on PSR-18 and PSR-17, so the application brings the HTTP client and adds authentication there.
- Default conventions: `GET`, `PATCH` and `DELETE` on `/{resource}/{id}`, `GET` and `POST` on `/{resource}`. A `404`
  means not found.
- Services differ, so a `Dialect` decides URLs, methods, the response envelope, pagination, the query parameters and
  where a generated identifier comes from.
- No transactions. A failed flush leaves earlier requests applied.

## Testing

- An `InMemoryAdapter` for the tests of the object manager, which needs no server.
- One contract test class that every adapter has to pass.
- SQL on SQLite in the core suite, plus a CI job for PostgreSQL and MySQL.
- MongoDB against a replica set in CI, in `tests/MongoDB`.
- The web service against a fake PSR-18 client.

## Steps

One pull request each.

- [ ] **1. Mapping changes.** The four rows above. No storage code.
- [ ] **2. Reading.** `Storage`, `ObjectManager`, identity map, `find()`, lazy references, `InMemoryAdapter`.
- [ ] **3. Writing.** Unit of work, change tracking, ordering, generated identifiers, `findBy()`.
- [ ] **4. MongoDB adapter.** Read and write, and the contract tests.
- [ ] **5. SQL adapter.** `SqlFormat` and the DBAL adapter.
- [ ] **6. Web service adapter.**
- [ ] **7. Batch loading.** Load pending references of a store in one query, to avoid one per object.

4 to 6 do not depend on each other. SQL tests the design hardest (generated identifiers, foreign keys, flat rows), so
sketch `SqlFormat` before step 3 is final.

## Out of scope for now

Cascades, orphan removal, inverse relations, events, optimistic locking, refreshing managed objects, inheritance, and
moving objects between stores.
