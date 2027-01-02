<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\DBAL;

use Alcaeus\Storage\Adapter\InMemoryQuery;
use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\DBAL\DbalStorage;
use Alcaeus\Storage\DBAL\SelectQuery;
use Alcaeus\Storage\DBAL\TableAdapter;
use Alcaeus\Storage\DBAL\ViewAdapter;
use Alcaeus\Storage\Exception\UnsupportedQuery;
use Alcaeus\Storage\Test\AdapterContractTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\Attributes\CoversClass;

use function json_decode;

#[CoversClass(DbalStorage::class)]
#[CoversClass(SelectQuery::class)]
#[CoversClass(TableAdapter::class)]
#[CoversClass(ViewAdapter::class)]
class TableAdapterTest extends AdapterContractTestCase
{
    private Connection $connection;

    private DbalStorage $dbal;

    protected function setUp(): void
    {
        // Backticks keep the case of a name, which PostgreSQL would otherwise change
        $schema = new Schema();

        $authors = $schema->createTable('authors');
        $authors->addColumn('id', 'string', ['length' => 50]);
        $authors->addColumn('name', 'string', ['length' => 100]);
        $authors->addColumn('mentor', 'string', ['length' => 50, 'notnull' => false]);
        $authors->setPrimaryKey(['id']);
        $authors->addForeignKeyConstraint('authors', ['mentor'], ['id']);

        $articles = $schema->createTable('articles');
        $articles->addColumn('id', 'string', ['length' => 50]);
        $articles->addColumn('title', 'string', ['length' => 100]);
        $articles->addColumn('author', 'string', ['length' => 50]);
        $articles->addColumn('views', 'integer');
        $articles->addColumn('rating', 'float');
        $articles->addColumn('published', 'boolean');
        $articles->addColumn('summary', 'string', ['length' => 100, 'notnull' => false]);
        $articles->addColumn('`publishedAt`', 'datetime_immutable', ['notnull' => false]);
        $articles->addColumn('source', 'json', ['notnull' => false]);
        $articles->addColumn('tags', 'json');
        $articles->addColumn('counters', 'json');
        $articles->setPrimaryKey(['id']);
        $articles->addForeignKeyConstraint('authors', ['author'], ['id']);

        $comments = $schema->createTable('comments');
        $comments->addColumn('id', 'string', ['length' => 50]);
        $comments->addColumn('text', 'string', ['length' => 100]);
        $comments->addColumn('`replyTo`', 'string', ['length' => 50, 'notnull' => false]);
        $comments->setPrimaryKey(['id']);
        $comments->addForeignKeyConstraint('comments', ['`replyTo`'], ['id']);

        $this->connection = Database::connect();
        Database::create($this->connection, $schema);

        $this->dbal = new DbalStorage($this->connection);
    }

    protected function createAdapter(string $storeName, string $className): StorageAdapter
    {
        return $this->dbal->table($storeName);
    }

    public function testUnmappedFieldsOfEmbeddedObjectsAreKept(): void
    {
        $this->createArticles();
        $this->connection->update('articles', ['source' => '{"title":"Notes","year":1843,"isbn":"123"}'], ['id' => 'a1']);

        $manager = $this->createManager();
        $article = $this->article($manager, 'a1');
        self::assertNotNull($article->source);
        $article->source->title = 'Changed';
        $manager->flush();

        $source = $this->connection->fetchOne("SELECT source FROM articles WHERE id = 'a1'");
        self::assertIsString($source);
        // MySQL does not keep the order of the keys
        self::assertEquals(['title' => 'Changed', 'year' => 1843, 'isbn' => '123'], json_decode($source, true));
    }

    public function testFindBy(): void
    {
        $this->createArticles();
        $manager = $this->createManager();

        self::assertSame(['a1', 'a3'], $this->ids($manager->findBy('articles', new SelectQuery(
            static fn (QueryBuilder $builder) => $builder
                ->where($builder->expr()->eq('author', $builder->createNamedParameter('ada')))
                ->orderBy('id'),
        ))));
    }

    public function testJoinsOnlySelectTheColumnsOfTheStore(): void
    {
        $this->createArticles();

        // Both tables have an "id" column
        self::assertSame(['a1', 'a3'], $this->ids($this->createManager()->findBy('articles', new SelectQuery(
            static fn (QueryBuilder $builder) => $builder
                ->innerJoin(SelectQuery::ALIAS, 'authors', 'a', 'a.id = t.author')
                ->where($builder->expr()->eq('a.name', $builder->createNamedParameter('Ada')))
                ->orderBy('t.id'),
        ))));
    }

    public function testQueriesOfOtherAdaptersAreNotSupported(): void
    {
        $this->expectException(UnsupportedQuery::class);
        $this->createManager()->findBy('articles', new InMemoryQuery());
    }
}
