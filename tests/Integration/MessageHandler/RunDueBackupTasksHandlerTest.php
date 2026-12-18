<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\Entity\BackupTask;
use App\Message\RunBackupTask;
use App\Message\RunDueBackupTasks;
use App\Service\BackupRunService;
use App\Tests\Factory\BackupTaskFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * ExecuteScheduledBackupTasksCommand et ResetInoperativeBackupTasksCommand dans Laravel.
 */
final class RunDueBackupTasksHandlerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    // Un mercredi (jour 3).
    private const string MINUTE = '2026-12-16 02:30:00';

    public function testItDispatchesTheTasksDueAtTheScheduledMinute(): void
    {
        self::mockTime(self::MINUTE);
        $daily = BackupTaskFactory::createOne(['timeToRunAt' => '02:30']);
        $weekly = BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY, 'timeToRunAt' => '02:30', 'weeklyDay' => 3]);
        $cron = BackupTaskFactory::createOne(['frequency' => null, 'timeToRunAt' => null, 'customCronExpression' => '*/15 2 * * *']);
        BackupTaskFactory::createOne(['timeToRunAt' => '02:31']);
        BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY, 'timeToRunAt' => '02:30', 'weeklyDay' => 4]);
        BackupTaskFactory::createOne(['timeToRunAt' => '02:30', 'pausedAt' => new \DateTimeImmutable('-1 day')]);
        BackupTaskFactory::createOne(['timeToRunAt' => '02:30', 'status' => BackupTask::STATUS_RUNNING, 'lastScriptUpdateAt' => new \DateTimeImmutable()]);
        BackupTaskFactory::createOne(['frequency' => null, 'timeToRunAt' => null]);

        $this->dispatch(new \DateTimeImmutable(self::MINUTE));

        self::assertSame([$daily->getId(), $weekly->getId(), $cron->getId()], $this->queuedTaskIds());
        $weekly = self::getContainer()->get(EntityManagerInterface::class)->find(BackupTask::class, $weekly->getId());
        self::assertEquals(new \DateTimeImmutable(self::MINUTE), $weekly?->getLastScheduledWeeklyRunAt());
        self::assertNull(self::getContainer()->get(EntityManagerInterface::class)->find(BackupTask::class, $daily->getId())?->getLastScheduledWeeklyRunAt());
    }

    public function testItUsesTheScheduledMinuteRatherThanTheCurrentTime(): void
    {
        self::mockTime('2026-12-16 02:40:00');
        $task = BackupTaskFactory::createOne(['timeToRunAt' => '02:30']);

        $this->dispatch(new \DateTimeImmutable(self::MINUTE));

        self::assertSame([$task->getId()], $this->queuedTaskIds());
    }

    public function testItSkipsAMinuteMoreThanAnHourLate(): void
    {
        self::mockTime('2026-12-16 03:31:00');
        BackupTaskFactory::createOne(['timeToRunAt' => '02:30']);

        $this->dispatch(new \DateTimeImmutable(self::MINUTE));

        self::assertSame([], $this->queuedTaskIds());
    }

    public function testItResetsTheTasksStuckInRunning(): void
    {
        self::mockTime(self::MINUTE);
        // BACKUP_JOB_TIMEOUT (1800 s) + 300 s de marge.
        $stuck = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING, 'lastScriptUpdateAt' => new \DateTimeImmutable('2026-12-16 01:54:59')]);
        $recent = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING, 'lastScriptUpdateAt' => new \DateTimeImmutable('2026-12-16 01:55:01')]);
        $locked = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING, 'lastScriptUpdateAt' => new \DateTimeImmutable('2026-12-16 01:00:00')]);
        $neverUpdated = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING]);
        $lock = self::getContainer()->get(LockFactory::class)->createLock(BackupRunService::taskLockName($locked));
        self::assertTrue($lock->acquire());

        try {
            $this->dispatch(new \DateTimeImmutable(self::MINUTE));
        } finally {
            $lock->release();
        }

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $stuck = $entityManager->find(BackupTask::class, $stuck->getId());
        self::assertSame(BackupTask::STATUS_READY, $stuck?->getStatus());
        self::assertNull($stuck->getLastScriptUpdateAt());
        self::assertSame(BackupTask::STATUS_RUNNING, $entityManager->find(BackupTask::class, $recent->getId())?->getStatus());
        self::assertSame(BackupTask::STATUS_RUNNING, $entityManager->find(BackupTask::class, $locked->getId())?->getStatus());
        self::assertSame(BackupTask::STATUS_RUNNING, $entityManager->find(BackupTask::class, $neverUpdated->getId())?->getStatus());
    }

    private function dispatch(\DateTimeImmutable $minute): void
    {
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new RunDueBackupTasks($minute));
    }

    /**
     * @return list<int>
     */
    private function queuedTaskIds(): array
    {
        return array_map(static function (\Symfony\Component\Messenger\Envelope $envelope): int {
            $message = $envelope->getMessage();
            self::assertInstanceOf(RunBackupTask::class, $message);

            return $message->backupTaskId;
        }, array_values(self::getQueuedMessages('backups')));
    }
}
