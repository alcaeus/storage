<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage;

use Alcaeus\Metadata\Exception\Codec\UnsupportedValue;
use Alcaeus\Metadata\Exception\Store\UnknownStore;
use Alcaeus\Storage\Adapter\InMemoryAdapter;
use Alcaeus\Storage\Exception\NotReadable;
use Alcaeus\Storage\Exception\ObjectNotFound;
use Alcaeus\Storage\Exception\StoreMismatch;
use Alcaeus\Storage\Exception\UnmanageableClass;
use Alcaeus\Storage\ManagedObject;
use Alcaeus\Storage\ObjectManager;
use Alcaeus\Storage\Storage;
use Alcaeus\Tests\Storage\Fixtures\FormatOnlyAdapter;
use Alcaeus\Tests\Storage\Fixtures\Settings;
use Alcaeus\Tests\Storage\Fixtures\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\TypeInfo\Type;

use function assert;
use function json_encode;

#[CoversClass(Storage::class)]
#[CoversClass(ObjectManager::class)]
#[CoversClass(ManagedObject::class)]
#[CoversClass(InMemoryAdapter::class)]
#[CoversClass(ObjectNotFound::class)]
#[CoversClass(NotReadable::class)]
#[CoversClass(StoreMismatch::class)]
#[CoversClass(UnmanageableClass::class)]
class ReadingTest extends TestCase
{
    private Storage $storage;
    private ObjectManager $manager;

    protected function setUp(): void
    {
        $this->storage = new Storage();
        $this->storage->addStore('users', User::class, new InMemoryAdapter([
            ['id' => 'ada', 'fullName' => 'Ada', 'mentor' => 'grace'],
            ['id' => 'grace', 'fullName' => 'Grace', 'mentor' => 'ada'],
            ['id' => 'orphan', 'fullName' => 'Orphan', 'mentor' => 'nobody'],
        ]));
        $this->manager = $this->storage->createObjectManager();
    }

    public function testFind(): void
    {
        $user = $this->findUser('ada');

        self::assertSame('ada', $user->id);
        self::assertSame('Ada', $user->name);
    }

    public function testFindReturnsNullForAnUnknownIdentifier(): void
    {
        self::assertNull($this->manager->find('users', 'nobody'));
    }

    public function testThereIsOneObjectPerIdentifier(): void
    {
        $user = $this->findUser('ada');

        self::assertSame($user, $this->manager->find('users', 'ada'));
        self::assertSame($user, $this->manager->hydrate('users', (object) ['id' => 'ada', 'fullName' => 'Changed']));
        self::assertSame('Ada', $user->name);
    }

    public function testManagersDoNotShareObjects(): void
    {
        self::assertNotSame($this->findUser('ada'), $this->storage->createObjectManager()->find('users', 'ada'));
    }

    public function testReferencesAreLoadedOnAccess(): void
    {
        $user = $this->findUser('ada');
        $mentor = $user->mentor;
        assert($mentor !== null);

        self::assertSame('grace', $mentor->id);
        self::assertTrue((new ReflectionClass(User::class))->isUninitializedLazyObject($mentor));
        self::assertSame('Grace', $mentor->name);
        self::assertSame($user, $mentor->mentor);
    }

    public function testFindLoadsAReference(): void
    {
        $mentor = $this->findUser('ada')->mentor;
        assert($mentor !== null);

        self::assertSame($mentor, $this->manager->find('users', 'grace'));
        self::assertFalse((new ReflectionClass(User::class))->isUninitializedLazyObject($mentor));
    }

    public function testHydrateFillsAReference(): void
    {
        $mentor = $this->findUser('ada')->mentor;
        assert($mentor !== null);

        $this->manager->hydrate('users', (object) ['id' => 'grace', 'fullName' => 'From a query']);

        self::assertSame('From a query', $mentor->name);
    }

    public function testReferenceToAMissingRecordFails(): void
    {
        $mentor = $this->findUser('orphan')->mentor;
        assert($mentor !== null);

        self::assertNull($this->manager->find('users', 'nobody'));

        $this->expectException(ObjectNotFound::class);
        $this->expectExceptionMessage('There is no object with identifier "nobody" in store "users".');
        $mentor->name;
    }

    public function testFailedHydrationLeavesNothingBehind(): void
    {
        try {
            $this->manager->hydrate('users', (object) ['id' => 'new', 'fullName' => ['not a string']]);
            self::fail('Expected an exception');
        } catch (UnsupportedValue) {
        }

        self::assertNull($this->manager->find('users', 'new'));
    }

    public function testManagedObjectsCannotBeUsedInAnotherStore(): void
    {
        $this->storage->addStore('admins', User::class, new InMemoryAdapter());
        $user = $this->findUser('ada');

        $codec = $this->storage->registry->getCodec('users', $this->manager);
        self::assertSame('ada', $codec->fieldCodec('mentor')->encode($user));

        $this->expectException(StoreMismatch::class);
        $this->manager->getIdentifier($this->storage->registry->getStore('admins'), $user, $this->storage->registry);
    }

    public function testUnmanagedObjectsAreIdentifiedByTheirProperty(): void
    {
        $store = $this->storage->registry->getStore('users');

        self::assertSame('linus', $this->manager->getIdentifier($store, new User('linus', 'Linus'), $this->storage->registry));
    }

    public function testStoresNeedAReader(): void
    {
        $this->storage->addStore('write_only', User::class, new FormatOnlyAdapter());

        $this->expectException(NotReadable::class);
        $this->manager->find('write_only', 'ada');
    }

    public function testClassesNeedAnIdentifier(): void
    {
        $this->storage->addStore('settings', Settings::class, new InMemoryAdapter());

        $this->expectException(UnmanageableClass::class);
        $this->manager->find('settings', 1);
    }

    public function testUnknownStore(): void
    {
        $this->expectException(UnknownStore::class);
        $this->storage->getAdapter('unknown');
    }

    public function testFormatComesFromTheAdapter(): void
    {
        $format = $this->storage->registry->getStore('users')->format;

        self::assertSame('"x"', json_encode($format->codecFor(Type::string(), $this->storage->registry, $this->manager)->encode('x')));
    }

    private function findUser(string $identifier): User
    {
        $user = $this->manager->find('users', $identifier);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
