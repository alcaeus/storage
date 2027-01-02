<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage;

use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Storage\Adapter\BatchReader;
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Adapter\InMemoryQuery;
use Alcaeus\Storage\Exception\ObjectNotFound;
use Alcaeus\Storage\ObjectManager;
use Alcaeus\Storage\Storage;
use Alcaeus\Tests\Storage\Fixtures\CountingAdapter;
use Alcaeus\Tests\Storage\Fixtures\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectManager::class)]
#[CoversClass(InMemoryAdapter::class)]
class BatchLoadingTest extends TestCase
{
    private CountingAdapter $adapter;
    private Storage $storage;
    private ObjectManager $manager;

    protected function setUp(): void
    {
        $this->adapter = new CountingAdapter(new InMemoryAdapter([
            ['id' => 'a', 'fullName' => 'A', 'mentor' => 'x'],
            ['id' => 'b', 'fullName' => 'B', 'mentor' => 'y'],
            ['id' => 'c', 'fullName' => 'C', 'mentor' => 'missing'],
            ['id' => 'x', 'fullName' => 'X'],
            ['id' => 'y', 'fullName' => 'Y'],
        ]));

        $this->storage = new Storage();
        $this->storage->addStore('users', User::class, $this->adapter);
        $this->manager = $this->storage->createObjectManager();
    }

    public function testPendingReferencesAreReadTogether(): void
    {
        [$a, $b, $c] = $this->users();

        self::assertSame('X', $a->mentor?->name);
        self::assertSame('Y', $b->mentor?->name);
        self::assertSame(['findMany x,y,missing'], $this->adapter->reads);

        $this->expectException(ObjectNotFound::class);
        $c->mentor?->name;
    }

    public function testASingleReferenceIsReadOnItsOwn(): void
    {
        $user = $this->manager->find('users', 'a');
        self::assertInstanceOf(User::class, $user);

        self::assertSame('X', $user->mentor?->name);
        self::assertSame(['find a', 'find x'], $this->adapter->reads);
    }

    public function testObjectsReadMeanwhileAreNotReadAgain(): void
    {
        [$a, $b] = $this->users();
        $this->manager->findBy('users', new InMemoryQuery(['id' => 'y']));

        self::assertSame('X', $a->mentor?->name);
        self::assertSame('Y', $b->mentor?->name);
        self::assertSame(['findMany x,missing'], $this->adapter->reads);
    }

    public function testAReferenceStaysPendingIfItCannotBeHydrated(): void
    {
        [$a] = $this->users();

        try {
            $this->manager->hydrate('users', (object) ['id' => 'x', 'fullName' => ['not a string']]);
            self::fail('Expected an exception');
        } catch (UnsupportedValue) {
        }

        self::assertSame('X', $a->mentor?->name);
        self::assertSame(['findMany y,missing,x'], $this->adapter->reads);
    }

    public function testRecordsThatWereNotAskedForAreIgnored(): void
    {
        $adapter = $this->createStub(BatchReader::class);
        $adapter->method('format')->willReturn($this->adapter->format());
        $adapter->method('findBy')->willReturn([
            (object) ['id' => 'a', 'fullName' => 'A', 'mentor' => 'x'],
            (object) ['id' => 'b', 'fullName' => 'B', 'mentor' => 'y'],
        ]);
        $adapter->method('findMany')->willReturn([
            (object) ['id' => 'other', 'fullName' => 'Other'],
            (object) ['id' => 'x', 'fullName' => 'X'],
        ]);
        $storage = new Storage();
        $storage->addStore('users', User::class, $adapter);

        $users = [...$storage->createObjectManager()->findBy('users', new InMemoryQuery())];

        self::assertInstanceOf(User::class, $users[0]);
        self::assertSame('X', $users[0]->mentor?->name);
    }

    /** @return list<User> The users with a mentor, whose mentors are not read yet */
    private function users(): array
    {
        $users = [];
        foreach ($this->manager->findBy('users', new InMemoryQuery(limit: 3)) as $user) {
            self::assertInstanceOf(User::class, $user);
            $users[] = $user;
        }

        return $users;
    }
}
