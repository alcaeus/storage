# Working with objects

## One object per record

A manager returns the same object for the same store and identifier:

```php
$manager->find('users', 'ada') === $manager->find('users', 'ada');   // true
```

It does not read that record again, so it does not see changes made elsewhere. Use a short-lived manager, and create a
new one to read fresh data.

| Method                        | What it does                                                             |
|-------------------------------|--------------------------------------------------------------------------|
| `find($store, $identifier)`   | Returns the object, or `null`                                            |
| `findBy($store, $query)`      | Returns the objects a [query](adapters.md) matches                       |
| `hydrate($store, $record)`    | Returns the object for a record that you read yourself                   |
| `persist($store, $object)`    | Marks a new object to be inserted                                        |
| `remove($object)`             | Marks an object to be deleted                                            |
| `flush()`                     | Writes everything                                                        |

`findBy()` reads from the store, so it does not find objects that were not flushed yet.

## References load when needed

A referenced object only has its identifier until you access something else. Reading `$post->author->id` takes no query.
Where the adapter can, the first access to one author loads all other authors the manager is waiting for, so a loop over
posts does not take a query per author.

If there is no record, the access throws `ObjectNotFound`. As the object that refers to it still holds that reference,
you cannot persist another object with the same identifier with this manager.

## Writing

`flush()` compares each loaded object with what was read, and writes only the changed fields. It orders the writes so
that referenced objects are inserted first and deleted last. Where new objects refer to each other in a circle, one
reference has to be nullable: it is left empty when inserting, and filled in afterwards. Deleting such a circle needs a
nullable reference too.

Nothing cascades:

- Persist every new object, including the ones that are only referenced.
- Removing an object does not remove what it refers to, and does not change objects that refer to it.

Identifiers cannot change once an object is managed.

## Transactions

Writes that follow each other and go to the same database run in one transaction, where the adapter supports that. A
flush across databases, or to a REST service, is **not atomic**.

If a write fails, `flush()` throws `FlushFailed`. Its `written` property lists what was written. The rest is still
pending, so calling `flush()` again tries it again:

```php
use Alcaeus\Storage\Exception\FlushFailed;

try {
    $manager->flush();
} catch (FlushFailed $exception) {
    error_log($exception->getMessage());
    $cause = $exception->getPrevious();
}
```

## Errors

Exceptions of the storage packages implement `Alcaeus\Storage\Exception\StorageException`.

| Exception               | Thrown when                                                                          |
|-------------------------|--------------------------------------------------------------------------------------|
| `ObjectNotFound`        | A reference has no record                                                            |
| `DuplicateIdentifier`   | The identifier is already taken                                                      |
| `UnpersistedReference`  | An object refers to one that was not persisted, or that has no record                |
| `StoreMismatch`         | An object of one store is used as one of another                                     |
| `NotManaged`            | Removing an object the manager does not know                                         |
| `IdentifierChanged`     | The identifier of a managed object was changed                                       |
| `UnmanageableClass`     | The class has no `#[Id]`                                                             |
| `NotReadable`           | Reading a store whose adapter cannot read                                            |
| `NotWritable`           | Writing to a read-only store                                                         |
| `UnsupportedQuery`      | The adapter cannot run the query                                                     |
| `FlushFailed`           | Writing failed                                                                       |
| `RecordNotFound`        | A record to update or delete is gone. Reaches you as the cause of `FlushFailed`      |

Mapping problems, such as a missing identifier or an unknown store, throw exceptions of `alcaeus/metadata`.
