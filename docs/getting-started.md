# Getting started

This guide maps two classes, and saves and loads objects of them. It uses the in-memory adapter, so there is no database
to set up. [Install the monorepo](../README.md#installation) first.

## The pieces

- A **mapped class** is a plain PHP class with attributes that say what to store.
- A **store** is a named place for objects of one class, such as a collection or a table.
- An **adapter** reads and writes the records of a store.
- **`Storage`** ties stores to adapters. One is enough for an application.
- An **`ObjectManager`** finds and writes objects. Use a new one for each unit of work, such as a request.

## Map your classes

```php
use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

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

#[MappedObject]
class Post
{
    /** @var list<string> */
    #[Field]
    public array $tags = [];

    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field]
        public string $title,
        #[Reference(store: 'users')]
        public User $author,
    ) {
    }
}
```

`#[Reference]` stores a link to an object in the store `users`. Without it, the user would be embedded in the post.

## Set up the stores

```php
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Storage;

$storage = new Storage();
$storage->addStore('users', User::class, new InMemoryAdapter());
$storage->addStore('posts', Post::class, new InMemoryAdapter());
```

To use a database, pass another adapter here. Nothing else changes, except for [queries](adapters.md).

## Save objects

```php
$manager = $storage->createObjectManager();

$ada = new User('ada', 'Ada');
$post = new Post('hello', 'Hello', $ada);

$manager->persist('users', $ada);
$manager->persist('posts', $post);
$manager->flush();
```

`persist()` only notes that an object is new. `flush()` writes, and inserts the user before the post that refers to it.
Your application chooses the identifiers.

## Load and change them

```php
$manager = $storage->createObjectManager();

$post = $manager->find('posts', 'hello');   // null if there is none
$post->title = 'Hello, world';
$post->author->name = 'Countess of Lovelace';

$manager->flush();
```

The author is loaded when `$post->author->name` is first accessed. Loaded objects need no `persist()`: `flush()` finds
what changed and writes only that.

## Remove them

```php
$manager->remove($post);
$manager->flush();
```

## Next

- [Mapping classes](mapping.md)
- [Working with objects](objects.md)
- [Adapters and queries](adapters.md)
