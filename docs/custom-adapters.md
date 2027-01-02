# Writing an adapter

An adapter reads and writes the records of one location. It never sees objects or property names: only records, field
names and values as its format stores them.

## Interfaces

Implement what the location can do. All of them extend `StorageAdapter`, which has `format()`.

| Interface       | For                                                   |
|-----------------|-------------------------------------------------------|
| `Reader`        | `find()` and `findBy()`                               |
| `BatchReader`   | Reading several records at once, to load references   |
| `Writer`        | `insert()`, `update()` and `delete()`                 |
| `Transactional` | Running writes in a transaction                       |

## An example

This adapter keeps each record in a JSON file. It has no queries.

```php
use Alcaeus\Metadata\Format\Format;
use Alcaeus\Metadata\Json\JsonFormat;
use Alcaeus\Storage\Adapter\Reader;
use Alcaeus\Storage\Adapter\Writer;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\DuplicateIdentifier;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Query;

final class JsonFileAdapter implements Reader, Writer
{
    public function __construct(private readonly string $directory, private readonly Format $format = new JsonFormat())
    {
    }

    public function format(): Format
    {
        return $this->format;
    }

    public function find(string $identifierField, mixed $identifier): ?stdClass
    {
        $path = $this->path($identifier);

        return is_file($path) ? json_decode(file_get_contents($path), flags: JSON_THROW_ON_ERROR) : null;
    }

    public function findBy(Query $query): iterable
    {
        throw new UnsupportedQuery('files cannot be queried.');
    }

    public function insert(string $identifierField, mixed $record): void
    {
        $identifier = $record->$identifierField;
        if (is_file($this->path($identifier))) {
            throw new DuplicateIdentifier($identifier);
        }

        $this->write($identifier, $record);
    }

    public function update(string $identifierField, mixed $identifier, Changes $changes, mixed $record): void
    {
        // Change the stored record, which may have fields that the class does not map
        $stored = $this->find($identifierField, $identifier) ?? throw new RecordNotFound($identifier);

        foreach ($changes->set as $field => $value) {
            $stored->$field = $value;
        }

        foreach ($changes->unset as $field) {
            unset($stored->$field);
        }

        $this->write($identifier, $stored);
    }

    public function delete(string $identifierField, mixed $identifier): void
    {
        $path = $this->path($identifier);
        if (! is_file($path)) {
            throw new RecordNotFound($identifier);
        }

        unlink($path);
    }

    private function path(mixed $identifier): string
    {
        // Identifiers are not safe as file names
        return $this->directory . '/' . hash('sha256', serialize($identifier)) . '.json';
    }

    private function write(mixed $identifier, stdClass $record): void
    {
        file_put_contents($this->path($identifier), json_encode($record, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }
}
```

## Test it

Extend the contract tests that the included adapters pass. They need PHPUnit 12.4 or higher. Return an empty location for
each store:

```php
use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\Test\AdapterContractTestCase;

final class JsonFileAdapterTest extends AdapterContractTestCase
{
    protected function createAdapter(string $storeName, string $className): StorageAdapter
    {
        $directory = sys_get_temp_dir() . '/' . uniqid($storeName, true);
        mkdir($directory);

        return new JsonFileAdapter($directory);
    }
}
```

The contract does not cover queries, as every adapter has its own. Test those yourself.
