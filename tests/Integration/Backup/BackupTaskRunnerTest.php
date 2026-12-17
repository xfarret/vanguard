<?php

declare(strict_types=1);

namespace App\Tests\Integration\Backup;

use App\Backup\BackupRequestFactory;
use App\Backup\BackupTaskRunner;
use App\BackupEngine\BackupEngine;
use App\BackupEngine\EngineSettings;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Notification\BackupTaskNotifier;
use App\Entity\BackupTask;
use App\Entity\BackupTaskData;
use App\Entity\BackupTaskLog;
use App\Entity\RemoteServer;
use App\Entity\Script;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\ScriptFactory;
use App\Tests\Unit\BackupEngine\Fake\FakeDestination;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Ce que AbstractBackupTask::handle() enregistrait en base autour d'une sauvegarde.
 */
final class BackupTaskRunnerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private FakeSftpClient $sftp;

    private MockClock $clock;

    private bool $connectionRefused = false;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-16 10:20:30', 'UTC');
        $this->sftp = new FakeSftpClient();
        $this->sftp->directories[] = '/var/www';
        $this->sftp
            ->on('/^du --version/', 'du (GNU coreutils) 9.1')
            ->on('/^du -sb/', '2048')
            ->on('/^df -P/', '1000000')
            ->on('/^test -f/', '1024')
            ->on('/^stat -c/', '1024')
            ->on('/^\/tmp\/script_/', 'maintenance');
    }

    public function testItRecordsASuccessfulBackup(): void
    {
        $script = ScriptFactory::createOne(['type' => Script::TYPE_PRESCRIPT]);
        $task = BackupTaskFactory::createOne(['remoteServer' => RemoteServerFactory::new(['connectivityStatus' => RemoteServer::STATUS_OFFLINE])]);
        $task->addScript($script);
        $this->entityManager()->flush();

        $result = $this->runner()->run($task);

        self::assertTrue($result->successful, $result->output);
        $this->entityManager()->clear();
        $task = $this->entityManager()->find(BackupTask::class, $task->getId());
        self::assertInstanceOf(BackupTask::class, $task);
        self::assertSame(BackupTask::STATUS_READY, $task->getStatus());
        self::assertEquals($this->clock->now(), $task->getLastRunAt());
        self::assertNull($task->getLastScriptUpdateAt());
        self::assertSame(RemoteServer::STATUS_ONLINE, $task->getRemoteServer()?->getConnectivityStatus());

        $log = $this->entityManager()->getRepository(BackupTaskLog::class)->findOneBy(['backupTask' => $task]);
        self::assertInstanceOf(BackupTaskLog::class, $log);
        self::assertSame($result->output, $log->getOutput());
        self::assertNotNull($log->getSuccessfulAt());
        self::assertNotNull($log->getFinishedAt());

        $data = $this->entityManager()->getRepository(BackupTaskData::class)->findOneBy(['backupTask' => $task]);
        self::assertInstanceOf(BackupTaskData::class, $data);
        self::assertSame(1024, $data->getSize());

        $script = $this->entityManager()->find(Script::class, $script->getId());
        self::assertSame('maintenance', $script?->getOutput());
        self::assertNotNull($script->getSuccessfulAt());
        self::assertQueuedEmailCount(0);
    }

    public function testItRecordsAFailedBackup(): void
    {
        $this->connectionRefused = true;
        $task = BackupTaskFactory::createOne();

        $result = $this->runner()->run($task);

        self::assertFalse($result->successful);
        $this->entityManager()->clear();
        $log = $this->entityManager()->getRepository(BackupTaskLog::class)->findOneBy(['backupTask' => $task->getId()]);
        self::assertInstanceOf(BackupTaskLog::class, $log);
        self::assertStringEndsWith("Error in backup process: SSH Login failed: refused\n", $log->getOutput());
        self::assertNull($log->getSuccessfulAt());
        self::assertNotNull($log->getFinishedAt());
        self::assertSame(BackupTask::STATUS_READY, $this->entityManager()->find(BackupTask::class, $task->getId())?->getStatus());
        self::assertNull($this->entityManager()->getRepository(BackupTaskData::class)->findOneBy(['backupTask' => $task->getId()])?->getSize());
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailSubjectContains($email, 'Backup task failed');
    }

    private function runner(): BackupTaskRunner
    {
        $settings = new EngineSettings(retryDelaySeconds: 0);
        $connector = new readonly class ($this) implements SshConnector {
            public function __construct(private BackupTaskRunnerTest $test)
            {
            }

            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                return $this->test->connect();
            }
        };
        $engine = new BackupEngine($connector, new FakeDestination(), new RemoteCommands(new NullLogger(), $settings), $this->clock, new NullLogger(), $settings);

        return new BackupTaskRunner($engine, new BackupRequestFactory(), $this->entityManager(), $this->clock, self::getContainer()->get(BackupTaskNotifier::class));
    }

    /**
     * @internal appelée par le faux connecteur
     */
    public function connect(): SftpClient
    {
        if ($this->connectionRefused) {
            throw new SshConnectionException('SSH Login failed: refused');
        }

        return $this->sftp;
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
