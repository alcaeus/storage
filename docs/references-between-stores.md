# References between stores

A reference names the store of its target, and that store can use any adapter. This chapter builds a small shop, whose
data lives in three places:

| Objects   | Where they live                           | Adapter                       |
|-----------|-------------------------------------------|-------------------------------|
| Customers | The SQL database that holds the accounts  | `alcaeus/storage-dbal`        |
| Orders    | MongoDB                                   | `alcaeus/storage-mongodb`     |
| Products  | A catalogue service that another team runs | `alcaeus/storage-rest`       |

An order belongs to a customer, and each of its lines to a product.

## Map the classes

```php
use Alcaeus\Metadata\Attribute\Field;
use Alcaeus\Metadata\Attribute\Id;
use Alcaeus\Metadata\Attribute\MappedObject;
use Alcaeus\Metadata\Attribute\Reference;

#[MappedObject]
class Customer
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
class Product
{
    public function __construct(
        #[Id]
        public readonly string $id,
        #[Field]
        public string $name,
        #[Field]
        public int $priceInCents,
    ) {
    }
}

#[MappedObject]
class OrderLine
{
    public function __construct(
        #[Reference(store: 'products')]
        public Product $product,
        #[Field]
        public int $quantity,
        // Copied, as the order must not change when the catalogue does
        #[Field]
        public int $priceInCents,
    ) {
    }
}

#[MappedObject]
class Order
{
    /** @var list<OrderLine> */
    #[Field]
    public array $lines = [];

    public function __construct(
        #[Id]
        public readonly string $id,
        #[Reference(store: 'customers')]
        public Customer $customer,
    ) {
    }
}
```

The classes say nothing about databases. `#[Reference(store: 'customers')]` only names a store, which has to hold objects
of the class of the property. `OrderLine` is embedded in the order, and can hold a reference of its own.

## Set up the stores

`$httpClient` is any PSR-18 client, and `$factory` a PSR-17 factory for requests and streams, as described in the
[REST package](../packages/storage-rest/README.md):

```php
use Alcaeus\Storage\DBAL\DbalStorage;
use Alcaeus\Storage\MongoDB\MongoDBStorage;
use Alcaeus\Storage\Rest\RestStorage;
use Alcaeus\Storage\Storage;
use Doctrine\DBAL\DriverManager;
use MongoDB\Client;

$accounts = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => 'accounts.db']));
$shop = new MongoDBStorage(new Client('mongodb://localhost'));
$catalogue = new RestStorage($httpClient, $factory, $factory, 'https://catalogue.example.com');

$storage = new Storage();
$storage->addStore('customers', Customer::class, $accounts->table('customers'));
$storage->addStore('orders', Order::class, $shop->collection('shop', 'orders'));
$storage->addStore('products', Product::class, $catalogue->readOnlyResource('products'));
```

The `customers` table has the columns `id` and `name`.

## Place an order

One manager works with all stores:

```php
$manager = $storage->createObjectManager();

$customer = new Customer('ada', 'Ada');
$mug = $manager->find('products', 'mug');

$order = new Order('2027-0001', $customer);
$order->lines = [new OrderLine($mug, 2, $mug->priceInCents)];

$manager->persist('customers', $customer);
$manager->persist('orders', $order);
$manager->flush();
```

The customer is inserted into SQL before the order is inserted into MongoDB. The product is not written, as it did not
change. The order document holds only identifiers:

```json
{"_id": "2027-0001", "lines": [{"product": "mug", "quantity": 2, "priceInCents": 1200}], "customer": "ada"}
```

An identifier is stored the way the *referring* store stores its type. An `ObjectId`, for example, is an ObjectId in
MongoDB and a string in SQL.

## Follow the references

```php
$manager = $storage->createObjectManager();
$order = $manager->find('orders', '2027-0001');   // reads MongoDB

echo $order->customer->id;                        // "ada", without reading SQL
echo $order->customer->name;                      // reads SQL
echo $order->lines[0]->product->name;             // asks the catalogue
```

Each reference is loaded from its own store, when it is first needed. SQL and MongoDB can read several records at once,
so the customers of a list of orders take one query. The REST adapter cannot, so each product takes a request. A manager
loads each product only once, however many lines refer to it.

## Find the orders of a customer

References go one way: a customer has no list of orders. Query the store that holds the references instead, with the
identifier as it is stored:

```php
use Alcaeus\Storage\MongoDB\FindQuery;

$orders = $manager->findBy('orders', new FindQuery(['customer' => 'ada']));
$ordersWithMugs = $manager->findBy('orders', new FindQuery(['lines.product' => 'mug']));
```

A query cannot join stores. To find the orders of all customers with a certain name, query the customers first, then the
orders with their identifiers.

## What no database checks for you

- **A flush is not atomic across stores.** If inserting the order fails, the new customer stays in SQL.
  [`FlushFailed`](objects.md#transactions) says what was written, and the rest is still pending.
- **There are no foreign keys.** Deleting a customer leaves their orders as they are, and reading
  `$order->customer->name` then throws `ObjectNotFound`. Decide in your application what happens to them.
- **Every referenced object needs a record.** Referring to a new customer without persisting it fails. A product has to
  come from the catalogue: its store is read-only, so a new one cannot be persisted.
