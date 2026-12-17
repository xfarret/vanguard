<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\NotificationStream;
use App\Entity\RemoteServer;
use App\Entity\Script;
use App\Entity\Tag;
use App\Entity\User;
use App\Security\OwnerVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Les six policies de Laravel (BackupDestinationPolicy, BackupTaskPolicy…).
 */
final class OwnerVoterTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function resources(): iterable
    {
        yield 'backup task' => [BackupTask::class, 'You do not own this backup task.'];
        yield 'notification stream' => [NotificationStream::class, 'You do not own this notification stream.'];
        yield 'remote server' => [RemoteServer::class, 'You do not own this remote server.'];
        yield 'script' => [Script::class, 'You do not own this script.'];
        yield 'tag' => [Tag::class, 'You do not own this tag.'];
        yield 'backup destination' => [BackupDestination::class, 'You do not have permission to update this backup destination.'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('resources')]
    public function testTheOwnerIsGranted(string $class, string $reason): void
    {
        $owner = self::user(1);

        foreach ([OwnerVoter::VIEW, OwnerVoter::UPDATE, OwnerVoter::FORCE_DELETE] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, new OwnerVoter()->vote(self::token($owner), self::resource($class, $owner), [$attribute]));
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('resources')]
    public function testAnotherUserIsDeniedWithTheLaravelReason(string $class, string $reason): void
    {
        $vote = new Vote();

        $result = new OwnerVoter()->vote(self::token(self::user(2)), self::resource($class, self::user(1)), [OwnerVoter::UPDATE], $vote);

        self::assertSame(VoterInterface::ACCESS_DENIED, $result);
        self::assertSame([$reason], $vote->reasons);
    }

    public function testOnlyBackupDestinationsHaveADeleteRule(): void
    {
        $owner = self::user(1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, new OwnerVoter()->vote(self::token($owner), self::resource(BackupDestination::class, $owner), [OwnerVoter::DELETE]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, new OwnerVoter()->vote(self::token($owner), self::resource(Tag::class, $owner), [OwnerVoter::DELETE]));
    }

    private static function user(int $id): User
    {
        $user = new User()->setEmail('user'.$id.'@example.com');
        new \ReflectionProperty(User::class, 'id')->setValue($user, $id);

        return $user;
    }

    private static function token(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    /**
     * @param class-string $class
     */
    private static function resource(string $class, User $owner): BackupDestination|BackupTask|NotificationStream|RemoteServer|Script|Tag
    {
        $resource = new \ReflectionClass($class)->newInstanceWithoutConstructor();
        \assert($resource instanceof BackupDestination || $resource instanceof BackupTask || $resource instanceof NotificationStream || $resource instanceof RemoteServer || $resource instanceof Script || $resource instanceof Tag);
        $resource->setUser($owner);

        return $resource;
    }
}
