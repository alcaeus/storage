# Storage component

Status: accepted, being implemented

## Goal

A storage layer on top of the mapping: it reads and writes objects, keeps track of their identity, and leaves the actual
input and output to adapters. The first adapters are MongoDB, SQL through Doctrine DBAL, and plain REST services that
speak JSON.

This answers open question 1 of [the database-agnostic plan](database-agnostic-plan.md): the mapping still does no input
or output, but a component next to it does.

## Decisions

| Question | Decision |
|---|---|
| How are objects written? | A unit of work: `persist()`, `remove()`, `flush()`, with change tracking |
| What does SQL support cover? | What DBAL does portably. Adapters declare what they can do through interfaces |
| What is a "JSON API"? | A plain REST service that speaks JSON, not the [JSON:API](https://jsonapi.org) specification |
| Who assigns identifiers? | The application. Identifiers that the backend generates are not supported |
| Where does it live? | A monorepo with the mapping library. [`alcaeus/graph`](https://github.com/alcaeus/graph) stays separate |

## Packages

Each package has its own directory and `composer.json`. Splitting them into read-only repositories waits until they are
published to Packagist.

| Package | Directory | Holds |
|---|---|---|
| `alcaeus/metadata` | `packages/metadata` | Mapping, codecs, `MongoDBFormat`, `JsonFormat`. MongoDB stays optional |
| `alcaeus/storage` | `packages/storage` | `Storage`, `ObjectManager`, adapter interfaces, in-memory adapter, adapter contract tests |
| `alcaeus/storage-mongodb` | `packages/storage-mongodb` | MongoDB adapter |
| `alcaeus/storage-dbal` | `packages/storage-dbal` | DBAL adapter and `SqlFormat` |
| `alcaeus/storage-rest` | `packages/storage-rest` | REST adapter |

The root `composer.json` is `alcaeus/storage-monorepo`, as it cannot have the name of a package it contains. It
`replace`s all packages and is what Composer sees when installing from the Git repository. Its requirements are those
that every package needs. Dependencies of single adapters are only suggested, so that nobody has to install
`ext-mongodb` to use DBAL; until the packages are published, applications require them themselves.

CI installs and tests each package on its own, so that an undeclared dependency fails the build. It also analyses the
source of each package with nothing but its requirements and suggestions installed, so that a dependency that is only
listed for development is caught.

## Concepts

| Concept | Meaning |
|---|---|
| `Storage` | Long-lived: ties each store to an adapter. Shares one `MetadataRegistry` |
| `ObjectManager` | Short-lived: identity map and unit of work. Implements `ReferenceResolver` |
| `StorageAdapter` | Reads and writes the records of one location, such as a table or a collection. Knows nothing about objects |

```php
$storage = new Storage();
$storage->addStore('users', User::class, $mongo->collection('app', 'users'));
$storage->addStore('posts', Post::class, $sql->table('posts'));
$storage->addStore('tags', Tag::class, $api->resource('tags'));

$manager = $storage->createObjectManager();

$post = new Post(title: 'Hello', author: $manager->find('users', $userId));
$manager->persist('posts', $post);
$manager->flush();
```

The adapter supplies the format (`MongoDBFormat`, `SqlFormat`, `JsonFormat`), and `Storage` adds the `StoreMetadata` to
the registry. Only classes with an identifier can be managed.

## Adapters

Adapters declare capabilities through interfaces, so that a view or a read-only service is a valid store.

| Interface | Methods |
|---|---|
| `StorageAdapter` | `format()` |
| `Reader` | `find(identifierField, identifier)`, `findBy(Query)` |
| `Writer` | `insert(identifierField, record)`, `update(identifierField, identifier, changes, record)`, `delete(identifierField, identifier)` |
| `Transactional` | `transactionScope()`, `transactional(Closure)` |
| `BatchReader` | `findMany(identifierField, identifiers)` |

- Field names and values are given as stored. Adapters never see property names or PHP values.
- `insert()` gets a record that already holds its identifier.
- `update()` gets both the changed fields and the whole record, and uses what it needs: `$set` and `$unset` in MongoDB,
  changed columns in SQL, `PATCH` or `PUT` over HTTP.
- `update()` and `delete()` fail if nothing matched.
- `transactionScope()` returns the same object for adapters that share a transaction, such as two tables of one
  connection.
- A transaction may run its closure again, as MongoDB retries transient errors.

## Object manager

### Identity

- One object per store and identifier. The key is built from the identifier as stored, so that `ObjectId` and `Uuid`
  work. Identifiers read from a record are decoded and encoded again first, so that `"1"` and `1` are the same object.
- An object belongs to exactly one store. Persisting it in a second one fails, and so does referencing it as an object
  of another store.
- `find()` returns the managed object without reading it again. `findBy()` reads, but returns managed objects unchanged.
- References are lazy ghosts that are loaded through the adapter on first access, and fail with `ObjectNotFound` if
  there is no record. The ghost keeps its identifier then, so that there are never two objects for one record.

### Change tracking

- After hydrating, the manager keeps a snapshot of the encoded fields, not of the stored record. Loose decoding would
  otherwise make unchanged objects look changed.
- `flush()` encodes again and compares field by field using `serialize()`. This also catches changes inside mutable
  embedded objects.
- Only changed fields are written, so that fields the class does not map survive an update.
- A changed embedded object is written as a whole, including the unmapped fields it was read with. The codec keeps them
  with the object, so they follow it to another property or list position. A new or cloned object does not have them.
- Ghosts that were never loaded are skipped.
- Taking the snapshot loads embedded lazy objects. That is acceptable for now.
- Changing the identifier of a managed object fails.

### Flushing

- Everything that can be checked is checked before the first write: references to objects that were not persisted,
  changes in a read-only store and changed identifiers.
- Inserts are ordered so that referenced objects come first, which foreign keys need. Then
  updates, then deletes in reverse order. The graph of the metadata orders the classes; only objects of classes that can
  form a cycle are ordered by their references.
- Deletes go by the references the records hold, not the ones the objects hold now. Removed objects are loaded to find
  them.
- A cycle of new objects is broken at a reference that is a nullable property: it is inserted empty and updated
  afterwards. A cycle without one is inserted as it is. Before deleting a cycle, such references are emptied.
- A reference to a new object that was not persisted fails. Nothing cascades.
- Adjacent writes with the same transaction scope run in one transaction. **A flush across scopes is not atomic.**
  The error says what was written.
- The manager stays usable after a failed write. What was rolled back or not tried is still pending.
- Deleted objects, and references without a record, leave the identity map but stay known, so that records may keep
  referring to them. A reference to one cannot be newly written.

## Changes to the mapping

These come first, as the component cannot be built without them.

| Today | Problem | Change |
|---|---|---|
| The `ReferenceResolver` is a property of `MetadataRegistry` | Each manager needs its own identity map, but all should share metadata. The manager and the registry would also depend on each other | Pass the resolver to `getCodec()`, carried through `Format::codecFor()` |
| `ReferenceCodec` reads the identifier of a referenced object itself | The manager cannot know which objects a record refers to, also from embedded objects, and cannot leave a reference empty to break a cycle | The resolver provides the identifier: `ReferenceResolver::getIdentifier()` |
| `decode()` creates a new ghost and sets the identifier itself | The manager has to look up the identifier before creating an object | Add `decodeIdentifier($record)` to `HydratingCodec` |
| `encode()` returns a whole record, and reads every property | No per-field comparison. It throws for a property that the stored record did not have | Add `encodeFields($object)`, which skips uninitialized properties, and make `createRecord()` public |
| Only `ObjectCodec` knows that the identifier is `_id`, and field codecs are private | Queries and updates need the stored name and the codec of a property | Add `storedFieldName($property)` and `fieldCodec($property)` |

Changing `Format::codecFor()` and `ReferenceResolver` breaks the interfaces, which is fine while the library is
unpublished.

## Identifiers

- The application assigns identifiers (`ObjectId`, `Uuid`, natural keys), and has to set one before persisting an
  object.
- Identifiers that the backend generates (auto-increment, `POST` to a service) are out of scope.
- Composite identifiers stay out of scope. SQL tables with composite keys cannot be mapped yet.

## Queries

`Query` is an interface without methods. Each adapter has query classes of its own, in the terms of its location, using
field names and values as stored, and may understand those of other adapters. `findBy()` passes the query to the adapter
and hydrates the records. An adapter throws for a query it does not understand or cannot express; it never filters in
memory. A common vocabulary for criteria, order and limits is left for later, as it quickly runs into features that only
some locations have.

Records read with the adapter's own client can also be passed to `ObjectManager::hydrate($store, $record)`, and join the
identity map.

## The adapters

### MongoDB

- A thin layer over `MongoDB\Collection`, using raw BSON documents and no collection codec.
- Transactions need a replica set, so they are switched on explicitly.

### SQL

Uses `doctrine/dbal` 4, without the ORM.

| DBAL provides | The adapter has to handle |
|---|---|
| `insert()`, `update()`, `delete()` with quoting left to the caller | Quoting table and column names |
| `QueryBuilder`, including limit and offset per platform | Building criteria, and `IS NULL` |
| `transactional()`, with savepoints | Nothing |
| No portable upsert or `RETURNING` | Not needed: the manager knows whether to insert or update |

A table is read and written; a view is only read.

`SqlFormat` is new. A row and an embedded object are both mapped objects, but only the former becomes columns, so it
encodes the object of the store itself and hands the properties to a second format for column values:

| PHP type | Column |
|---|---|
| Scalars, backed enums | The matching column type. Parameters are bound by PHP type, so that `false` works |
| `DateTimeInterface` | Platform format, converted to UTC. The offset is lost, and on most platforms the microseconds |
| `Uuid`, `ObjectId` | String |
| Embedded objects, lists, maps | One JSON column, encoded with the JSON codecs |
| `#[Reference]` | Foreign key column |
| List of references | JSON column. Join tables are out of scope |

Out of scope: schema generation and migrations, joins, and optimistic locking.

### REST

- Built on PSR-18 and PSR-17, so the application brings the HTTP client and adds authentication there.
- Default conventions: `GET`, `PATCH` and `DELETE` on `/{resource}/{id}`, `GET` and `POST` on `/{resource}`. A `404`
  means not found.
- Services differ, so a `Dialect` decides URLs, methods, the response envelope, pagination and the query
  parameters.
- No transactions. A failed flush leaves earlier requests applied.

## Testing

- An `InMemoryAdapter` for the tests of the object manager, which needs no server.
- One contract test class that every adapter has to pass, shipped in `alcaeus/storage` for other adapters.
- SQL on SQLite in the core suite, plus a CI job for PostgreSQL and MySQL.
- MongoDB against a replica set in CI.
- The REST adapter against a fake PSR-18 client.

## Steps

One pull request each.

- [x] **1. Monorepo.** Move the library to `packages/metadata`, add the root package and the per-package CI job.
- [x] **2. Mapping changes.** The rows above. No storage code.
- [x] **3. Reading.** `Storage`, `ObjectManager`, identity map, `find()`, lazy references, `InMemoryAdapter`.
- [x] **4. Writing.** Unit of work, change tracking, ordering, `findBy()`, contract tests.
- [x] **5. MongoDB adapter.**
- [ ] **6. SQL adapter.** `SqlFormat` and the DBAL adapter.
- [ ] **7. REST adapter.**
- [ ] **8. Batch loading.** Load pending references of a store in one query, to avoid one per object.

Steps 5 to 7 do not depend on each other. SQL tests the design hardest (foreign keys, flat rows), so its needs are part of the design above rather than an afterthought.

## Future scope

- **Identifier generators**: assign an identifier when an object is first persisted, without taking it from the
  database, similar to the generator strategies of the Doctrine ODM.
- **Upsert** as a kind of write. Not every adapter can do one, so it would be another capability.
- **A query vocabulary** shared by adapters, see [Queries](#queries).

## Out of scope for now

Cascades, orphan removal, inverse relations, events, optimistic locking, refreshing or detaching managed objects,
inheritance, and moving objects between stores.
