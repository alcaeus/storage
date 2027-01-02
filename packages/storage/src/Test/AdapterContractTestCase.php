<?php

declare(strict_types=1);

namespace Alcaeus\Storage\Test;

use Alcaeus\Storage\Adapter\StorageAdapter;
use Alcaeus\Storage\Adapter\Transactional;
use Alcaeus\Storage\Exception\FlushFailed;
use Alcaeus\Storage\Exception\RecordNotFound;
use Alcaeus\Storage\ObjectManager;
use Alcaeus\Storage\Storage;
use Alcaeus\Storage\Test\Model\Article;
use Alcaeus\Storage\Test\Model\Author;
use Alcaeus\Storage\Test\Model\Comment;
use Alcaeus\Storage\Test\Model\Source;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

use function array_map;
use function assert;

/**
 * The behaviour every adapter that can read and write has to show. Extend it for an adapter, and return an adapter for
 * each store, backed by a location that is empty at the start of each test
 */
abstract class AdapterContractTestCase extends TestCase
{
    private ?Storage $storage = null;

    /**
     * Returns the adapter for one of the stores "authors", "articles" or "comments"
     *
     * @param class-string $className The class of the store, one of the classes in the Model namespace
     */
    abstract protected function createAdapter(string $storeName, string $className): StorageAdapter;

    public function testStoredValuesAreReadAgain(): void
    {
        $manager = $this->createManager();
        $author = new Author('ada', 'Ada');
        $article = new Article('a1', 'Hello', $author);
        $article->views = 3;
        // Needs more digits than PHP prints by default
        $article->rating = 1234567.891234567;
        $article->published = true;
        $article->publishedAt = new DateTimeImmutable('2026-03-04T05:06:07+00:00');
        $article->source = new Source('Notes', 1843);
        $article->tags = ['a', 'b'];
        $article->counters = ['likes' => 2];

        $manager->persist('articles', $article);
        $manager->persist('authors', $author);
        $manager->flush();

        $stored = $this->article($this->createManager(), 'a1');
        self::assertSame('Hello', $stored->title);
        self::assertSame(3, $stored->views);
        self::assertSame(1234567.891234567, $stored->rating);
        self::assertTrue($stored->published);
        self::assertNull($stored->summary);
        self::assertEquals($article->publishedAt, $stored->publishedAt);
        self::assertSame('Notes', $stored->source?->title);
        self::assertSame(1843, $stored->source->year);
        self::assertSame(['a', 'b'], $stored->tags);
        self::assertSame(['likes' => 2], $stored->counters);
        self::assertSame('Ada', $stored->author->name);
    }

    public function testUnknownIdentifiersFindNothing(): void
    {
        self::assertNull($this->createManager()->find('authors', 'nobody'));
    }

    public function testChangesAreWritten(): void
    {
        $this->createArticles();

        $manager = $this->createManager();
        $article = $this->article($manager, 'a1');
        $article->title = 'Changed';
        $article->published = false;
        $article->source = null;
        $article->tags = [];
        $manager->flush();

        $stored = $this->article($this->createManager(), 'a1');
        self::assertSame('Changed', $stored->title);
        self::assertFalse($stored->published);
        self::assertNull($stored->source);
        self::assertSame([], $stored->tags);
        self::assertSame(10, $stored->views);
    }

    public function testRemovedObjectsAreDeleted(): void
    {
        $this->createArticles();

        $manager = $this->createManager();
        $article = $this->article($manager, 'a1');
        $manager->remove($article);
        $manager->remove($article->author);
        $manager->remove($this->article($manager, 'a2'));
        $manager->remove($this->article($manager, 'a3'));
        $manager->flush();

        $manager = $this->createManager();
        self::assertNull($manager->find('articles', 'a1'));
        self::assertNull($manager->find('authors', 'ada'));
    }

    public function testUpdatingAMissingRecordFails(): void
    {
        $this->createArticles();

        $manager = $this->createManager();
        $article = $this->article($manager, 'a1');
        $this->deleteArticle('a1');
        $article->title = 'Changed';

        $this->assertFlushFails($manager, RecordNotFound::class);
    }

    public function testDeletingAMissingRecordFails(): void
    {
        $this->createArticles();

        $manager = $this->createManager();
        $manager->remove($this->article($manager, 'a1'));
        $this->deleteArticle('a1');

        $this->assertFlushFails($manager, RecordNotFound::class);
    }

    public function testSeveralReferencesAreRead(): void
    {
        $this->createArticles();
        $manager = $this->createManager();
        $articles = [$this->article($manager, 'a1'), $this->article($manager, 'a2'), $this->article($manager, 'a3')];

        self::assertSame(
            ['Ada', 'Grace', 'Ada'],
            array_map(static fn (Article $article) => $article->author->name, $articles),
        );
    }

    public function testNewObjectsMayReferToEachOther(): void
    {
        $manager = $this->createManager();
        $ada = new Author('ada', 'Ada');
        $grace = new Author('grace', 'Grace');
        $ada->mentor = $grace;
        $grace->mentor = $ada;

        $manager->persist('authors', $ada);
        $manager->persist('authors', $grace);
        $manager->flush();

        $stored = $this->createManager()->find('authors', 'ada');
        self::assertInstanceOf(Author::class, $stored);
        self::assertSame($stored, $stored->mentor?->mentor);
        self::assertSame('Grace', $stored->mentor->name);
    }

    public function testReferencedObjectsAreWrittenFirst(): void
    {
        $manager = $this->createManager();
        $first = new Comment('c1', 'first');
        $reply = new Comment('c2', 'reply');
        $reply->replyTo = $first;

        // The reply is persisted first, but has to be written second
        $manager->persist('comments', $reply);
        $manager->persist('comments', $first);
        $manager->flush();

        $stored = $this->createManager()->find('comments', 'c2');
        self::assertInstanceOf(Comment::class, $stored);
        self::assertSame('reply', $stored->text);
        self::assertSame('first', $stored->replyTo?->text);
        self::assertSame('c1', $stored->replyTo->id);
    }

    public function testRemovalsFollowWhatIsStored(): void
    {
        $this->createArticles();

        $manager = $this->createManager();
        $article = $this->article($manager, 'a1');
        $ada = $article->author;
        // The record still refers to ada, whatever the object says
        $article->author = $this->article($manager, 'a2')->author;
        $manager->remove($this->article($manager, 'a3'));
        $manager->remove($ada);
        $manager->remove($article);
        $manager->flush();

        self::assertNull($this->createManager()->find('authors', 'ada'));
    }

    public function testObjectsReferringToDeletedOnesCanStillBeFlushed(): void
    {
        $this->createArticles();

        $manager = $this->createManager();
        $article = $this->article($manager, 'a2');
        $manager->remove($article);
        $manager->flush();
        $manager->flush();

        self::assertNull($this->createManager()->find('articles', 'a2'));
    }

    public function testObjectsReferringToEachOtherCanBeRemoved(): void
    {
        $manager = $this->createManager();
        $ada = new Author('ada', 'Ada');
        $grace = new Author('grace', 'Grace');
        $ada->mentor = $grace;
        $grace->mentor = $ada;
        $manager->persist('authors', $ada);
        $manager->persist('authors', $grace);
        $manager->flush();

        $manager = $this->createManager();
        $stored = $manager->find('authors', 'ada');
        self::assertInstanceOf(Author::class, $stored);
        $mentor = $stored->mentor;
        self::assertNotNull($mentor);
        $manager->remove($stored);
        $manager->remove($mentor);
        $manager->flush();

        self::assertNull($this->createManager()->find('authors', 'ada'));
        self::assertNull($this->createManager()->find('authors', 'grace'));
    }

    public function testFailedTransactionsAreRolledBack(): void
    {
        $this->createArticles();
        $manager = $this->createManager();

        if (! $this->storage()->getAdapter('authors') instanceof Transactional) {
            self::markTestSkipped('The adapter has no transactions.');
        }

        $manager->persist('authors', new Author('linus', 'Linus'));
        // There is an author with this identifier already, which the manager does not know about
        $manager->persist('authors', new Author('ada', 'Another Ada'));

        try {
            $manager->flush();
            self::fail('Expected the flush to fail');
        } catch (FlushFailed $exception) {
            self::assertSame([], $exception->written);
        }

        self::assertNull($this->createManager()->find('authors', 'linus'));
    }

    protected function createManager(): ObjectManager
    {
        return $this->storage()->createObjectManager();
    }

    protected function storage(): Storage
    {
        if ($this->storage === null) {
            $this->storage = new Storage();
            foreach (['authors' => Author::class, 'articles' => Article::class, 'comments' => Comment::class] as $name => $className) {
                $this->storage->addStore($name, $className, $this->createAdapter($name, $className));
            }
        }

        return $this->storage;
    }

    protected function createArticles(): void
    {
        $manager = $this->createManager();
        $ada = new Author('ada', 'Ada');
        $grace = new Author('grace', 'Grace');
        $manager->persist('authors', $ada);
        $manager->persist('authors', $grace);

        $first = new Article('a1', 'First', $ada);
        $first->views = 10;
        $first->published = true;
        $first->summary = 'Short';
        $first->source = new Source('Notes', 1843);
        $first->tags = ['a'];

        $second = new Article('a2', 'Second', $grace);
        $second->views = 15;

        $third = new Article('a3', 'Third', $ada);
        $third->views = 20;

        foreach ([$first, $second, $third] as $article) {
            $manager->persist('articles', $article);
        }

        $manager->flush();
    }

    protected function article(ObjectManager $manager, string $identifier): Article
    {
        $article = $manager->find('articles', $identifier);
        self::assertInstanceOf(Article::class, $article);

        return $article;
    }

    private function deleteArticle(string $identifier): void
    {
        $manager = $this->createManager();
        $manager->remove($this->article($manager, $identifier));
        $manager->flush();
    }

    /** @param class-string $previous */
    private function assertFlushFails(ObjectManager $manager, string $previous): void
    {
        try {
            $manager->flush();
            self::fail('Expected the flush to fail');
        } catch (FlushFailed $exception) {
            self::assertInstanceOf($previous, $exception->getPrevious());
        }
    }

    /**
     * @param list<object> $articles
     *
     * @return list<string>
     */
    protected function ids(array $articles): array
    {
        return array_map(static function (object $article): string {
            assert($article instanceof Article);

            return $article->id;
        }, $articles);
    }
}
