<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Entity\UserSuspension;
use App\Repository\BackupTaskLogRepository;
use App\Repository\BackupTaskRepository;
use App\Repository\PersonalAccessTokenRepository;
use App\Repository\UserRepository;
use App\Repository\UserSuspensionRepository;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\PersonalAccessTokenFactory;
use App\Tests\Factory\TwoFactorAuthenticationFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\UserSuspensionFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Méthodes de repository qui remplacent les scopes Eloquent (docs/inventaire-laravel.md).
 */
final class RepositoryScopesTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testBackupTasksNotPausedAndReady(): void
    {
        $active = BackupTaskFactory::createOne();
        $paused = BackupTaskFactory::createOne(['pausedAt' => new \DateTimeImmutable()]);
        $running = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING]);
        $repository = self::getContainer()->get(BackupTaskRepository::class);

        self::assertSame([$active->getId(), $running->getId()], array_map(static fn (BackupTask $t): ?int => $t->getId(), $repository->findNotPaused()));
        self::assertSame([$active->getId(), $paused->getId()], array_map(static fn (BackupTask $t): ?int => $t->getId(), $repository->findReady()));
    }

    public function testAnotherTaskRunningOnTheSameServer(): void
    {
        $repository = self::getContainer()->get(BackupTaskRepository::class);
        $running = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING]);
        $sameServer = BackupTaskFactory::createOne(['remoteServer' => $running->getRemoteServer()]);
        $ready = BackupTaskFactory::createOne();
        $readyNeighbour = BackupTaskFactory::createOne(['remoteServer' => $ready->getRemoteServer()]);

        self::assertTrue($repository->isAnotherTaskRunningOnSameServer($sameServer));
        self::assertFalse($repository->isAnotherTaskRunningOnSameServer($running));
        self::assertFalse($repository->isAnotherTaskRunningOnSameServer($readyNeighbour));
    }

    public function testPersonalAccessTokensExpiringAndNeedingNotification(): void
    {
        self::mockTime('2026-12-16 12:00:00');
        $soon = PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-18 12:00:00')]);
        $notifiedToday = PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-18 12:00:00'), 'lastNotificationSentAt' => new \DateTimeImmutable('2026-12-16 08:00:00')]);
        $notifiedLongAgo = PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-19 12:00:00'), 'lastNotificationSentAt' => new \DateTimeImmutable('2026-12-14 08:00:00')]);
        PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-25 12:00:00')]);
        PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-15 12:00:00')]);
        $repository = self::getContainer()->get(PersonalAccessTokenRepository::class);
        $ids = static fn (array $tokens): array => array_map(static fn (PersonalAccessToken $t): ?int => $t->getId(), $tokens);

        self::assertEqualsCanonicalizing([$soon->getId(), $notifiedToday->getId(), $notifiedLongAgo->getId()], $ids($repository->findExpiringWithinThreeDays()));
        self::assertEqualsCanonicalizing([$soon->getId(), $notifiedLongAgo->getId()], $ids($repository->findNeedingNotification()));
    }

    public function testUserScopes(): void
    {
        self::mockTime('2026-12-16 12:00:00');
        $optedIn = UserFactory::createOne(['weeklySummaryOptInAt' => new \DateTimeImmutable()]);
        $quiet = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('+1 day')]);
        $outdated = UserFactory::createOne();
        $recent = UserFactory::createOne();
        TwoFactorAuthenticationFactory::createOne(['authenticatableId' => $outdated->getId(), 'recoveryCodesGeneratedAt' => new \DateTimeImmutable('2025-11-01')]);
        TwoFactorAuthenticationFactory::createOne(['authenticatableId' => $recent->getId(), 'recoveryCodesGeneratedAt' => new \DateTimeImmutable('2026-06-01')]);
        $repository = self::getContainer()->get(UserRepository::class);
        $ids = static fn (array $users): array => array_map(static fn (User $u): ?int => $u->getId(), $users);

        self::assertSame([$optedIn->getId()], $ids($repository->findOptedInToReceiveSummaryEmails()));
        self::assertSame([$quiet->getId()], $ids($repository->findWithQuietMode()));
        self::assertSame([$outdated->getId()], $ids($repository->findWithOutdatedBackupCodes()));
    }

    public function testSuspensions(): void
    {
        self::mockTime('2026-12-16 12:00:00');
        $suspended = UserFactory::createOne();
        $lifted = UserFactory::createOne();
        $expired = UserFactory::createOne();
        $free = UserFactory::createOne();
        $current = UserSuspensionFactory::createOne(['user' => $suspended, 'suspendedUntil' => new \DateTimeImmutable('2026-12-20')]);
        UserSuspensionFactory::createOne(['user' => $lifted, 'liftedAt' => new \DateTimeImmutable('2026-12-15')]);
        UserSuspensionFactory::createOne(['user' => $expired, 'suspendedUntil' => new \DateTimeImmutable('2026-12-10')]);
        $repository = self::getContainer()->get(UserSuspensionRepository::class);

        self::assertSame([$current->getId()], array_map(static fn (UserSuspension $s): ?int => $s->getId(), $repository->findActive()));
        self::assertTrue($repository->hasSuspendedAccount($suspended));
        self::assertFalse($repository->hasSuspendedAccount($lifted));
        self::assertFalse($repository->hasSuspendedAccount($expired));
        self::assertTrue($repository->hasPreviousSuspension($lifted));
        self::assertTrue($repository->hasPreviousSuspension($expired));
        self::assertFalse($repository->hasPreviousSuspension($free));
    }

    /**
     * Période qui passe par le 29 février (generateBackupSummaryData de Unit/Models/UserTest).
     */
    public function testBackupLogsAreCountedOverALeapDay(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $log = BackupTaskLogFactory::createOne(['backupTask' => $task, 'successfulAt' => new \DateTimeImmutable('2024-02-29 12:00:00')]);
        self::getContainer()->get(Connection::class)->update('backup_task_logs', ['created_at' => '2024-02-29 12:00:00'], ['id' => $log->getId()]);

        $counts = self::getContainer()->get(BackupTaskLogRepository::class)->countForUserBetween($user, new \DateTimeImmutable('2024-02-28 00:00:00'), new \DateTimeImmutable('2024-03-01 23:59:59'));

        self::assertSame(['total' => 1, 'successful' => 1], $counts);
    }

    public function testBackupCodesGeneratedExactlyOneYearAgoAreNotOutdated(): void
    {
        self::mockTime('2026-12-16 12:00:00');
        $user = UserFactory::createOne();
        TwoFactorAuthenticationFactory::createOne(['authenticatableId' => $user->getId(), 'recoveryCodesGeneratedAt' => new \DateTimeImmutable('2025-12-16 12:00:00')]);

        self::assertSame([], self::getContainer()->get(UserRepository::class)->findWithOutdatedBackupCodes());
    }

    public function testOnlyFinishedBackupLogsAreListed(): void
    {
        $task = BackupTaskFactory::createOne();
        BackupTaskLogFactory::createOne(['backupTask' => $task, 'finishedAt' => null]);
        $finished = BackupTaskLogFactory::createOne(['backupTask' => $task, 'finishedAt' => new \DateTimeImmutable()]);
        $repository = self::getContainer()->get(BackupTaskLogRepository::class);

        self::assertSame([$finished->getId()], array_map(static fn (BackupTaskLog $log): ?int => $log->getId(), $repository->findFinishedForTask($task)));
        self::assertSame(1, $repository->countFinishedForUser($task->getUser()));
    }
}
