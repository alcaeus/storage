# Mapping classes

Mapping is the job of [`alcaeus/metadata`](../packages/metadata/README.md), which has the full reference.

## Classes and fields

| Attribute          | On       | Meaning                                                          |
|--------------------|----------|------------------------------------------------------------------|
| `#[MappedObject]`  | Class    | Objects of the class can be stored                               |
| `#[Id]`            | Property | The identifier                                                   |
| `#[Field]`         | Property | A stored value                                                   |
| `#[Reference]`     | Property | A link to an object in a store                                   |

Only properties with an attribute are stored. The `ObjectManager` needs an `#[Id]`, so objects without one can only be
embedded.

The stored name is the name of the property, unless you give another. MongoDB always stores the identifier as `_id`.

```php
#[Field(fieldName: 'fullName')]
public string $name;
```

Loading an object does not call its constructor.

## Types

The type of the property decides how a value is stored. Scalars, backed enums, `DateTimeInterface`, UUIDs from
`symfony/uid`, arrays and nested objects work without further setup. `ObjectId` also works with the MongoDB and SQL
adapters.

PHP cannot say what is in an array, so say it in PHPDoc. Use `list<T>` for a list, and `array<string, T>` for a map:

```php
/** @var list<DateTimeImmutable> */
#[Field]
public array $reminders = [];
```

Loading converts values that can be converted without loss, such as `"1"` to an integer. Writing is strict. A value that
does not fit throws `UnsupportedValue`.

## Embedded objects

A property with a mapped class, and no `#[Reference]`, holds an object that is stored inside the other one:

```php
#[MappedObject]
class Address
{
    public function __construct(
        #[Field]
        public string $city,
    ) {
    }
}

#[MappedObject]
class Customer
{
    /** @var list<Address> */
    #[Field]
    public array $addresses = [];

    #[Field]
    public ?Address $billingAddress = null;

    public function __construct(
        #[Id]
        public readonly string $id,
    ) {
    }
}
```

An embedded object belongs to its parent: it is written when the parent is, and needs no `persist()`.

## References

```php
#[MappedObject]
class Task
{
    #[Reference(store: 'tasks')]
    public ?Task $parent = null;

    /** @var list<User> */
    #[Reference(store: 'users')]
    public array $watchers = [];

    public function __construct(
        #[Id]
        public readonly string $id,
    ) {
    }
}
```

The record holds the identifiers. The two stores may use different adapters, such as a task in MongoDB that refers to a
user in a SQL table, as [this example](references-between-stores.md) shows. There is no inverse side: to list the tasks of a parent, [query](adapters.md) for them.

MongoDB can store a DBRef instead of the identifier with `#[Alcaeus\Metadata\MongoDB\DbReference(store: 'users')]`.

## Fields that are not mapped

A record may have fields that the class does not, such as ones another application writes. Updates keep them, also in
embedded objects. They stay with the PHP object that was loaded, so replacing an embedded object with a new or cloned one
drops them:

```php
$customer->billingAddress->city = 'London';          // unmapped fields of the address are kept
$customer->billingAddress = new Address('London');   // they are dropped
```

A field that the class maps and a record lacks leaves the property at its default. Without a default it stays
uninitialized, and reading it is an error.

## Types of your own

To store a class in your own way, implement `Alcaeus\Metadata\Codec\Codec` and register it with the format of the
adapter:

```php
use Alcaeus\Metadata\Codec\Codec;
use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;

final readonly class Money
{
    public function __construct(public int $cents)
    {
    }
}

final class MoneyCodec implements Codec
{
    public function canDecode(mixed $value): bool
    {
        return is_int($value);
    }

    public function canEncode(mixed $value): bool
    {
        return $value instanceof Money;
    }

    public function decode(mixed $value): Money
    {
        return $this->canDecode($value) ? new Money($value) : throw UnsupportedValue::invalidDecodableValue($value);
    }

    public function encode(mixed $value): int
    {
        return $this->canEncode($value) ? $value->cents : throw UnsupportedValue::invalidEncodableValue($value);
    }
}
```

```php
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Storage\Adapter\InMemoryAdapter;

$format = new JsonFormat();
$format->register(Money::class, new MoneyCodec());

$adapter = new InMemoryAdapter(format: $format);
```

The database adapters have one format for all their stores: call `format()->register()` on `MongoDBStorage`,
`DbalStorage` or `RestStorage`. Register codecs before adding the stores.
