<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Service\Backup\BackupRunnerService;
use App\Service\Backup\BackupScheduleService;
use App\BackupEngine\EngineSettings;
use App\Command\CheckOverdueBackupsCommand;
use App\Entity\BackupTask;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use App\Manager\UserSuspensionManager;
use App\Service\BackupRunService;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Il est 12 h 30 le 17 décembre 2026. Avec BACKUP_JOB_TIMEOUT de 1800 s et la marge de
 * 300 s, une sauvegarde prévue avant 11 h 55 doit avoir réussi.
 */
final class CheckOverdueBackupsCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    /** @var list<string> */
    private array $errors = [];

    protected function setUp(): void
    {
        self::mockTime('2026-12-17 12:30:00');
    }

    public function testATaskWithoutRecentSuccessIsReported(): void
    {
        $task = $this->dailyTask('02:00', createdAt: '2026-12-01');
        $this->successAt($task, '2026-12-16 02:05:00');

        $this->check();

        self::assertCount(1, $this->errors);
        self::assertStringContainsString('has had no successful backup since its run expected at 2026-12-17T02:00:00+00:00', $this->errors[0]);
    }

    public function testATaskThatSucceededSinceItsLastRunIsNotReported(): void
    {
        $task = $this->dailyTask('02:00', createdAt: '2026-12-01');
        $this->successAt($task, '2026-12-17 02:10:00');

        $this->check();

        self::assertSame([], $this->errors);
    }

    public function testARunStillWithinTheTimeoutIsNotReported(): void
    {
        $task = $this->dailyTask('12:00', createdAt: '2026-12-01');
        $this->successAt($task, '2026-12-16 12:05:00');

        $this->check();

        self::assertSame([], $this->errors);
    }

    public function testANewTaskIsNotReportedBeforeItsFirstRun(): void
    {
        $this->dailyTask('02:00', createdAt: '2026-12-17 08:00:00');

        $this->check();

        self::assertSame([], $this->errors);
    }

    public function testPausedTasksAreIgnored(): void
    {
        BackupTaskFactory::new()->instantiateWith(Instantiator::withConstructor()->alwaysForce())->create([
            'frequency' => BackupTask::FREQUENCY_DAILY,
            'timeToRunAt' => '02:00',
            'pausedAt' => new \DateTimeImmutable('2026-12-10'),
            'createdAt' => new \DateTimeImmutable('2026-12-01'),
        ]);

        $this->check();

        self::assertSame([], $this->errors);
    }

    private function check(): void
    {
        $container = self::getContainer();
        $logger = new class ($this) extends AbstractLogger {
            public function __construct(private readonly CheckOverdueBackupsCommandTest $test)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $replace = [];
                foreach ($context as $key => $value) {
                    if (\is_scalar($value)) {
                        $replace['{'.$key.'}'] = (string) $value;
                    }
                }
                $this->test->record(strtr((string) $message, $replace));
            }
        };
        $command = new CheckOverdueBackupsCommand(new BackupRunService(
            $container->get(BackupTaskManager::class),
            $container->get(BackupTaskLogManager::class),
            $container->get(UserSuspensionManager::class),
            $container->get(BackupRunnerService::class),
            $container->get(BackupScheduleService::class),
            $container->get(LockFactory::class),
            new EngineSettings(longCommandTimeout: 1800),
            $container->get(MessageBusInterface::class),
            $container->get(ClockInterface::class),
            $logger,
        ));

        self::assertSame(0, $command(new SymfonyStyle(new ArrayInput([]), new BufferedOutput())));
    }

    /**
     * @internal appelée par le logger du test
     */
    public function record(string $message): void
    {
        $this->errors[] = $message;
    }

    private function dailyTask(string $time, string $createdAt): BackupTask
    {
        return BackupTaskFactory::new()->instantiateWith(Instantiator::withConstructor()->alwaysForce())->create([
            'frequency' => BackupTask::FREQUENCY_DAILY,
            'timeToRunAt' => $time,
            'createdAt' => new \DateTimeImmutable($createdAt),
        ]);
    }

    private function successAt(BackupTask $task, string $at): void
    {
        BackupTaskLogFactory::createOne(['backupTask' => $task, 'successfulAt' => new \DateTimeImmutable($at)]);
    }
}
