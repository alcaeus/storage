<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage;

use Alcaeus\Metadata\Exception\Reference\MissingIdentifier;
use Alcaeus\Metadata\Exception\Store\StoreClassMismatch;
use Alcaeus\Storage\Adapter\InMemoryQuery;
use Alcaeus\Storage\Changes;
use Alcaeus\Storage\Exception\DuplicateIdentifier;
use Alcaeus\Storage\Exception\FlushFailed;
use Alcaeus\Storage\Exception\IdentifierChanged;
use Alcaeus\Storage\Exception\NotManaged;
use Alcaeus\Storage\Exception\NotWritable;
use Alcaeus\Storage\Exception\ObjectNotFound;
use Alcaeus\Storage\Exception\StoreMismatch;
use Alcaeus\Storage\Exception\UnpersistedReference;
use Alcaeus\Storage\ObjectManager;
use Alcaeus\Storage\ReferenceOrder;
use Alcaeus\Storage\References;
use Alcaeus\Storage\Storage;
use Alcaeus\Storage\StoredState;
use Alcaeus\Storage\StronglyConnectedComponents;
use Alcaeus\Storage\Test\Model\Comment;
use Alcaeus\Tests\Storage\Fixtures\Link;
use Alcaeus\Tests\Storage\Fixtures\Node;
use Alcaeus\Tests\Storage\Fixtures\RecordingAdapter;
use Alcaeus\Tests\Storage\Fixtures\User;
use ArrayObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

use function array_diff;
use function array_map;
use function array_reverse;
use function array_slice;
use function array_values;
use function explode;
use function implode;

#[CoversClass(ObjectManager::class)]
#[CoversClass(ReferenceOrder::class)]
#[CoversClass(StronglyConnectedComponents::class)]
#[CoversClass(References::class)]
#[CoversClass(Changes::class)]
#[CoversClass(FlushFailed::class)]
#[CoversClass(DuplicateIdentifier::class)]
#[CoversClass(IdentifierChanged::class)]
#[CoversClass(ObjectNotFound::class)]
#[CoversClass(StoredState::class)]
#[CoversClass(NotManaged::class)]
#[CoversClass(NotWritable::class)]
#[CoversClass(UnpersistedReference::class)]
class WritingTest extends TestCase
{
    private Storage $storage;
    private ObjectManager $manager;

    /** @var ArrayObject<int, string> */
    private ArrayObject $log;

    private RecordingAdapter $users;
    private RecordingAdapter $nodes;
    private RecordingAdapter $comments;

    protected function setUp(): void
    {
        $this->log = new ArrayObject();
        $connection = new stdClass();
        $this->users = new RecordingAdapter('users', $this->log, $connection);
        $this->nodes = new RecordingAdapter('nodes', $this->log, $connection);
        $this->comments = new RecordingAdapter('comments', $this->log);

        $this->storage = new Storage();
        $this->storage->addStore('users', User::class, $this->users);
        $this->storage->addStore('nodes', Node::class, $this->nodes);
        $this->storage->addStore('comments', Comment::class, $this->comments);
        $this->manager = $this->storage->createObjectManager();
    }

    public function testOnlyChangedFieldsAreWritten(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada', 'mentor' => null, 'other' => 1]);

        $user = $this->findUser('ada');
        $this->manager->flush();
        self::assertSame([], $this->log->getArrayCopy());

        $user->name = 'Countess';
        $this->manager->flush();
        $this->manager->flush();

        self::assertSame(['begin', 'update users {"fullName":"Countess"}', 'commit'], $this->log->getArrayCopy());
        self::assertSame(1, $this->users->adapter->find('id', 'ada')?->other);
    }

    public function testChangesInEmbeddedObjectsAreDetected(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada']);
        $this->users->adapter->insert('id', (object) ['id' => 'grace', 'fullName' => 'Grace']);
        $this->nodes->adapter->insert('id', (object) ['id' => 1, 'parent' => 1, 'link' => ['user' => 'ada']]);

        $node = $this->manager->find('nodes', 1);
        self::assertInstanceOf(Node::class, $node);
        self::assertNotNull($node->link);
        $node->link->user = $this->findUser('grace');
        $this->manager->flush();

        self::assertSame(['begin', 'update nodes {"link":{"user":"grace"}}', 'commit'], $this->log->getArrayCopy());
    }

    public function testUnmappedFieldsOfEmbeddedObjectsAreKept(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada']);
        $this->users->adapter->insert('id', (object) ['id' => 'grace', 'fullName' => 'Grace']);
        $link = (object) ['user' => 'ada', 'since' => 1843];
        $this->nodes->adapter->insert('id', (object) ['id' => 1, 'parent' => 1, 'link' => $link]);

        $node = $this->manager->find('nodes', 1);
        self::assertInstanceOf(Node::class, $node);
        self::assertNotNull($node->link);
        $this->manager->flush();
        self::assertCount(0, $this->log);

        $node->link->user = $this->findUser('grace');
        $this->manager->flush();
        self::assertSame('update nodes {"link":{"user":"grace","since":1843}}', $this->log[1]);

        // Another object is another value
        $node->link = new Link($this->findUser('ada'));
        $this->manager->flush();
        self::assertSame('update nodes {"link":{"user":"ada"}}', $this->log[4]);
    }

    public function testWritesToOneScopeShareATransaction(): void
    {
        $user = new User('ada', 'Ada');
        $node = new Node(1);
        $node->link = new Link($user);
        $this->manager->persist('nodes', $node);
        $this->manager->persist('users', $user);
        $this->manager->persist('comments', new Comment('c1', 'hi'));

        $this->manager->flush();

        self::assertSame(
            ['begin', 'insert users', 'insert nodes', 'commit', 'begin', 'insert comments', 'commit'],
            $this->summary(),
        );
    }

    public function testInsertsUpdatesAndDeletesRunInThatOrder(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada', 'mentor' => 'grace']);
        $this->users->adapter->insert('id', (object) ['id' => 'grace', 'fullName' => 'Grace']);
        $this->users->adapter->insert('id', (object) ['id' => 'linus', 'fullName' => 'Linus']);

        $ada = $this->findUser('ada');
        $grace = $ada->mentor;
        self::assertNotNull($grace);
        $linus = $this->findUser('linus');

        // The referenced user is removed first, but has to be deleted last
        $this->manager->remove($grace);
        $this->manager->remove($ada);
        $linus->name = 'Torvalds';
        $this->manager->persist('users', new User('alan', 'Alan'));
        $this->manager->flush();

        self::assertSame(
            ['begin', 'insert users', 'update users', 'delete users', 'delete users', 'commit'],
            $this->summary(),
        );
        self::assertStringContainsString('ada', $this->log[3]);
        self::assertStringContainsString('grace', $this->log[4]);
    }

    public function testCyclesAreBrokenAtNullableReferences(): void
    {
        $first = new Node(2);
        $second = new Node(3);
        $first->parent = new Node(1);
        $second->parent = $first;
        $first->next = $second;

        $this->manager->persist('nodes', $first->parent);
        $this->manager->persist('nodes', $first);
        $this->manager->persist('nodes', $second);
        $this->manager->flush();

        self::assertSame(['begin', 'insert nodes', 'insert nodes', 'insert nodes', 'update nodes', 'commit'], $this->summary());
        self::assertSame('update nodes {"next":3}', $this->log[4]);
        self::assertSame(3, $second->id);

        $this->manager->flush();
        self::assertCount(6, $this->log);
    }

    public function testCyclesWithoutNullableReferencesAreInsertedAsTheyAre(): void
    {
        $first = new Node(1);
        $second = new Node(2);
        $first->parent = $second;
        $second->parent = $first;
        $this->manager->persist('nodes', $first);
        $this->manager->persist('nodes', $second);
        $this->manager->flush();

        self::assertSame(['begin', 'insert nodes', 'insert nodes', 'commit'], $this->summary());
        self::assertSame(2, $this->nodes->adapter->find('id', 1)?->parent);
    }

    public function testReferencesInListsAreNotLeftEmpty(): void
    {
        $first = new Node(1);
        $second = new Node(2);
        $second->parent = $first;
        $first->others = [$second];
        $this->manager->persist('nodes', $first);
        $this->manager->persist('nodes', $second);
        $this->manager->flush();

        self::assertSame(['begin', 'insert nodes', 'insert nodes', 'commit'], $this->summary());
    }

    public function testReferencedObjectsHaveToBePersisted(): void
    {
        $user = new User('ada', 'Ada');
        $user->mentor = new User('grace', 'Grace');
        $this->manager->persist('users', $user);

        try {
            $this->manager->flush();
            self::fail('Expected an exception');
        } catch (UnpersistedReference) {
        }

        // Nothing was written, so the manager can be used further
        $this->manager->persist('users', $user->mentor);
        $this->manager->flush();
        self::assertSame(['begin', 'insert users', 'insert users', 'commit'], $this->summary());
    }

    public function testReferencingANewObjectFromALoadedOne(): void
    {
        $this->comments->adapter->insert('id', (object) ['id' => '1', 'text' => 'first', 'replyTo' => null]);
        $comment = $this->manager->find('comments', '1');
        self::assertInstanceOf(Comment::class, $comment);

        $comment->replyTo = new Comment('2', 'new');
        $this->manager->persist('comments', $comment->replyTo);
        $this->manager->flush();

        self::assertSame('update comments {"replyTo":"2"}', $this->log[2]);
    }

    public function testReferencingAnObjectWithoutIdentifierFails(): void
    {
        $comment = new ReflectionClass(Comment::class)->newInstanceWithoutConstructor();
        $store = $this->storage->registry->getStore('comments');

        $this->expectException(MissingIdentifier::class);
        $this->manager->getIdentifier($store, $comment, $this->storage->registry);
    }

    public function testAFailedFlushCanBeRepeated(): void
    {
        $this->comments->failOn = 'insert';
        $this->manager->persist('users', new User('ada', 'Ada'));
        $comment = new Comment('c1', 'hi');
        $this->manager->persist('comments', $comment);

        try {
            $this->manager->flush();
            self::fail('Expected an exception');
        } catch (FlushFailed $exception) {
            self::assertSame(['insert of "ada" in store "users"'], $exception->written);
            self::assertSame(
                'Flush failed: Failed on purpose. Already written: insert of "ada" in store "users".',
                $exception->getMessage(),
            );
        }

        $this->comments->failOn = null;
        $this->log->exchangeArray([]);
        $this->manager->flush();

        self::assertSame(['begin', 'insert comments', 'commit'], $this->summary());
    }

    public function testDeletedObjectsCannotBeNewlyReferenced(): void
    {
        $grace = new User('grace', 'Grace');
        $this->manager->persist('users', $grace);
        $this->manager->flush();
        $this->manager->remove($grace);
        $this->manager->flush();

        $ada = new User('ada', 'Ada');
        $ada->mentor = $grace;
        $this->manager->persist('users', $ada);

        $this->expectException(UnpersistedReference::class);
        $this->manager->flush();
    }

    public function testDeletedObjectsCannotBeRemovedAgainButPersisted(): void
    {
        $user = new User('ada', 'Ada');
        $this->manager->persist('users', $user);
        $this->manager->flush();
        $this->manager->remove($user);
        $this->manager->flush();

        try {
            $this->manager->remove($user);
            self::fail('Expected an exception');
        } catch (NotManaged) {
        }

        $this->manager->persist('users', $user);
        $this->manager->flush();
        self::assertNotNull($this->users->adapter->find('id', 'ada'));
    }

    public function testMissingRecordsThatAreReferencedCannotBePersisted(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada', 'mentor' => 'ghost']);
        $ghost = $this->findUser('ada')->mentor;
        self::assertNotNull($ghost);

        // Looking for the record makes no difference
        foreach ([false, true] as $find) {
            if ($find) {
                self::assertNull($this->manager->find('users', 'ghost'));
            }

            try {
                $this->manager->persist('users', new User('ghost', 'Ghost'));
                self::fail('Expected an exception');
            } catch (DuplicateIdentifier) {
            }
        }

        try {
            $this->manager->persist('users', $ghost);
            self::fail('Expected an exception');
        } catch (ObjectNotFound) {
        }

        try {
            $this->manager->remove($ghost);
            self::fail('Expected an exception');
        } catch (NotManaged) {
        }

        $this->manager->flush();
        self::assertCount(0, $this->log);

        // A record written elsewhere is found
        $this->users->adapter->insert('id', (object) ['id' => 'ghost', 'fullName' => 'Ghost']);
        self::assertSame($ghost, $this->manager->find('users', 'ghost'));
        $ghost->name = 'Renamed';
        $this->manager->flush();
        self::assertSame('Renamed', $this->users->adapter->find('id', 'ghost')?->fullName);
    }

    public function testMissingRecordsCannotBeNewlyReferenced(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada', 'mentor' => 'ghost']);
        $ghost = $this->findUser('ada')->mentor;
        self::assertNull($this->manager->find('users', 'ghost'));

        $grace = new User('grace', 'Grace');
        $grace->mentor = $ghost;
        $this->manager->persist('users', $grace);

        $this->expectException(UnpersistedReference::class);
        $this->manager->flush();
    }

    public function testLongChainsOfNewObjectsAreWritten(): void
    {
        $comments = [new Comment('0', 'first')];
        for ($i = 1; $i < 2000; $i++) {
            $comment = new Comment((string) $i, 'reply');
            $comment->replyTo = $comments[$i - 1];
            $comments[] = $comment;
        }

        // Starting at the end, the whole chain has to be followed to find what to write first
        foreach (array_reverse($comments) as $comment) {
            $this->manager->persist('comments', $comment);
        }

        $this->manager->flush();

        self::assertStringContainsString('"id":"0"', $this->log[1]);
    }

    public function testCyclesAreEmptiedBeforeDeleting(): void
    {
        $first = new Node(1);
        $second = new Node(2);
        $second->parent = $first;
        $first->parent = $first;
        $first->next = $second;
        $this->manager->persist('nodes', $first);
        $this->manager->persist('nodes', $second);
        $this->manager->flush();
        $this->log->exchangeArray([]);

        $this->manager->remove($first);
        $this->manager->remove($second);
        $this->manager->flush();

        self::assertSame(['begin', 'update nodes', 'delete nodes', 'delete nodes', 'commit'], $this->summary());
        self::assertSame('update nodes {"next":null}', $this->log[1]);
        self::assertStringContainsString('2', $this->log[2]);
    }

    public function testObjectsAreWrittenByClassAlongTheMetadataGraph(): void
    {
        $this->manager->persist('nodes', $this->nodeLinkedTo('ada'));
        $this->manager->persist('comments', new Comment('c1', 'hi'));
        $this->manager->persist('nodes', $this->nodeLinkedTo('grace', 2));
        $this->manager->flush();

        self::assertSame(
            ['insert users', 'insert users', 'insert nodes', 'insert nodes', 'insert comments'],
            array_values(array_diff($this->summary(), ['begin', 'commit'])),
        );
    }

    private function nodeLinkedTo(string $name, int $id = 1): Node
    {
        $user = new User($name, $name);
        $this->manager->persist('users', $user);
        $node = new Node($id);
        $node->parent = $node;
        $node->link = new Link($user);

        return $node;
    }

    public function testFailedTransactionsAreRolledBack(): void
    {
        $this->nodes->failOn = 'update';
        $first = new Node(1);
        $second = new Node(2);
        $second->parent = $first;
        $first->next = $second;
        $this->manager->persist('nodes', $first);
        $this->manager->persist('nodes', $second);

        try {
            $this->manager->flush();
            self::fail('Expected an exception');
        } catch (FlushFailed $exception) {
            self::assertSame([], $exception->written);
        }

        self::assertNull($this->nodes->adapter->find('id', 1));
    }

    public function testRetriedTransactions(): void
    {
        $this->comments->retries = 2;
        $first = new Comment('c1', 'first');
        $second = new Comment('c2', 'second');
        $second->replyTo = $first;
        $this->manager->persist('comments', $first);
        $this->manager->persist('comments', $second);
        $this->manager->flush();

        self::assertSame('c1', $this->comments->adapter->find('id', 'c2')?->replyTo);
        self::assertSame($second, $this->manager->find('comments', 'c2'));
    }

    public function testPersistedObjectsAreFoundBeforeFlushing(): void
    {
        $user = new User('ada', 'Ada');
        $this->manager->persist('users', $user);
        $this->manager->persist('users', $user);

        self::assertSame($user, $this->manager->find('users', 'ada'));
    }

    public function testRemovedObjectsAreNotFound(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'ada', 'fullName' => 'Ada']);
        $user = $this->findUser('ada');
        $this->manager->remove($user);

        self::assertNull($this->manager->find('users', 'ada'));
        self::assertSame([], $this->manager->findBy('users', new InMemoryQuery()));

        // Persisting it again takes the removal back
        $this->manager->persist('users', $user);
        $this->manager->flush();
        self::assertSame($user, $this->manager->find('users', 'ada'));
        self::assertCount(0, $this->log);
    }

    public function testRemovingANewObjectForgetsIt(): void
    {
        $user = new User('ada', 'Ada');
        $this->manager->persist('users', $user);
        $this->manager->remove($user);
        $this->manager->flush();

        self::assertCount(0, $this->log);
        self::assertNull($this->manager->find('users', 'ada'));
    }

    public function testUnknownObjectsCannotBeRemoved(): void
    {
        $this->expectException(NotManaged::class);
        $this->manager->remove(new User('ada', 'Ada'));
    }

    public function testObjectsBelongToOneStore(): void
    {
        $this->storage->addStore('admins', User::class, new RecordingAdapter('admins', $this->log));
        $user = new User('ada', 'Ada');
        $this->manager->persist('users', $user);

        $this->expectException(StoreMismatch::class);
        $this->manager->persist('admins', $user);
    }

    public function testObjectsHaveToBeOfTheClassOfTheStore(): void
    {
        $this->expectException(StoreClassMismatch::class);
        $this->manager->persist('users', new Comment('c1', 'hi'));
    }

    public function testAssignedIdentifiersHaveToBeSet(): void
    {
        $this->storage->addStore('unset', Fixtures\Assigned::class, new RecordingAdapter('unset', $this->log));

        $this->expectException(MissingIdentifier::class);
        $this->manager->persist('unset', new Fixtures\Assigned());
    }

    public function testIdentifiersAreUnique(): void
    {
        $this->manager->persist('users', new User('ada', 'Ada'));

        $this->expectException(DuplicateIdentifier::class);
        $this->manager->persist('users', new User('ada', 'Another'));
    }

    public function testIdentifiersCannotBeChanged(): void
    {
        $node = new Node(1);
        $this->manager->persist('nodes', $node);
        $this->manager->flush();
        $node->id = 7;

        $this->expectException(IdentifierChanged::class);
        $this->manager->flush();
    }

    public function testReadOnlyStores(): void
    {
        $adapter = $this->createStub(Fixtures\ReadOnlyReader::class);
        $adapter->method('format')->willReturn($this->users->format());
        $adapter->method('find')->willReturn((object) ['id' => 'ada', 'fullName' => 'Ada']);
        $this->storage->addStore('view', User::class, $adapter);

        $user = $this->manager->find('view', 'ada');
        self::assertInstanceOf(User::class, $user);

        try {
            $this->manager->persist('view', new User('grace', 'Grace'));
            self::fail('Expected an exception');
        } catch (NotWritable) {
        }

        try {
            $this->manager->remove($user);
            self::fail('Expected an exception');
        } catch (NotWritable) {
        }

        $this->manager->persist('users', new User('linus', 'Linus'));
        $user->name = 'Changed';

        try {
            $this->manager->flush();
            self::fail('Expected an exception');
        } catch (NotWritable) {
        }

        self::assertCount(0, $this->log);
    }

    public function testNewObjectsCanReferToStoredOnesAndThemselves(): void
    {
        $this->users->adapter->insert('id', (object) ['id' => 'grace', 'fullName' => 'Grace']);
        $alan = new User('alan', 'Alan');
        $alan->mentor = $this->findUser('grace');
        $barbara = new User('barbara', 'Barbara');
        $barbara->mentor = $barbara;
        $this->manager->persist('users', $alan);
        $this->manager->persist('users', $barbara);
        $this->manager->flush();

        self::assertSame(['begin', 'insert users', 'insert users', 'commit'], $this->summary());
    }

    public function testReferencesWithoutOtherPropertiesAreNotLazy(): void
    {
        $this->storage->addStore('assigned', Fixtures\Assigned::class, $this->silentWriter());
        $store = $this->storage->registry->getStore('assigned');

        $reference = $this->manager->getReference($store, 'a', $this->storage->registry);

        self::assertFalse(new ReflectionClass($reference)->isUninitializedLazyObject($reference));
    }

    public function testObjectsThatCannotBeReadAreRemovedUnread(): void
    {
        $writer = $this->createMock(Fixtures\SilentWriter::class);
        $writer->method('format')->willReturn($this->users->format());
        $writer->expects(self::once())->method('delete')->with('id', 'ada');
        $this->storage->addStore('silent', User::class, $writer);
        $store = $this->storage->registry->getStore('silent');

        $this->manager->remove($this->manager->getReference($store, 'ada', $this->storage->registry));
        $this->manager->flush();
    }

    private function silentWriter(): Fixtures\SilentWriter
    {
        $writer = $this->createStub(Fixtures\SilentWriter::class);
        $writer->method('format')->willReturn($this->users->format());

        return $writer;
    }

    private function findUser(string $identifier): User
    {
        $user = $this->manager->find('users', $identifier);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    /** @return list<string> The log without the values */
    private function summary(): array
    {
        return array_map(
            static fn (string $entry) => implode(' ', array_slice(explode(' ', $entry), 0, 2)),
            array_values($this->log->getArrayCopy()),
        );
    }
}
