# alcaeus/storage-mongodb

Part of the [storage monorepo](../../README.md).

The MongoDB adapter for [`alcaeus/storage`](../storage/README.md). It needs `ext-mongodb` and
[`mongodb/mongodb`](https://github.com/mongodb/mongo-php-library), both 2.1 or higher, which installing the monorepo does
not add:

```bash
composer require mongodb/mongodb
```

## Usage

```php
use Alcaeus\Storage\MongoDB\MongoDBStorage;
use Alcaeus\Storage\Storage;
use MongoDB\Client;

$mongo = new MongoDBStorage(new Client('mongodb://localhost'), transactions: true);

$storage = new Storage();
$storage->addStore('users', User::class, $mongo->collection('app', 'users'));
```

- Objects are stored with `MongoDBFormat`. Register codecs of your own with `$mongo->format()->register()`.
- Transactions need a replica set or a sharded cluster, so they are switched on explicitly. A flush then writes all
  collections of the client in one transaction.
- Only changed fields are written, with `$set` and `$unset`.
- `findBy()` takes a `FindQuery` with a filter document and the options of a find, such as `sort` and `limit`:

  ```php
  $users = $manager->findBy('users', new FindQuery(['name' => 'Ada'], ['sort' => ['_id' => 1]]));
  ```

  Names and values are those of the documents. The filter may use operators, so do not build it from input that could
  add operators of its own.
- Documents you read with the client yourself can be passed to `ObjectManager::hydrate()`. Read them with the type map
  `['root' => 'bson']`.
