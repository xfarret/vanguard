<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Ssh\KeySshConnector;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Entity\BackupTaskLog;
use App\Message\RunBackupTask;
use App\MessageHandler\RunBackupTaskHandler;
use App\Service\BackupRunService;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\UserSuspensionFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Conditions de BackupTask::run() dans Laravel, et verrous qui remplacent le contrôle du
 * statut « running » des autres tâches du serveur.
 */
final class RunBackupTaskHandlerTest extends KernelTestCase
{
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    protected function setUp(): void
    {
        // Le moteur s'arrête à la connexion : la tâche est lancée, la sauvegarde échoue.
        self::getContainer()->set(KeySshConnector::class, new class () implements SshConnector {
            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                throw new SshConnectionException('SSH Login failed: test');
            }
        });
    }

    public function testTheMessageGoesThroughTheBackupsTransport(): void
    {
        $task = BackupTaskFactory::createOne();

        self::getContainer()->get(MessageBusInterface::class)->dispatch(new RunBackupTask((int) $task->getId()));
        self::assertQueuedMessageCount(1, 'backups', RunBackupTask::class);
        self::consumeQueuedMessages('backups');

        self::assertCount(1, $this->logs($task->getId()));
    }

    public function testItRunsTheTask(): void
    {
        $task = BackupTaskFactory::createOne();

        $result = $this->handle($task->getId());

        self::assertNotNull($result);
        self::assertFalse($result->successful);
        self::assertStringContainsString('SSH Login failed: test', $result->output);
        self::assertCount(1, $this->logs($task->getId()));
        self::assertTrue($this->lockFactory()->createLock('backup-task-'.$task->getId())->acquire(), 'Le verrou de la tâche est libéré.');
    }

    public function testItSkipsAUserWithASuspendedAccount(): void
    {
        $task = BackupTaskFactory::createOne();
        UserSuspensionFactory::createOne(['user' => $task->getUser()]);

        self::assertNull($this->handle($task->getId()));
        self::assertSame([], $this->logs($task->getId()));
    }

    public function testItSkipsAPausedTask(): void
    {
        $task = BackupTaskFactory::createOne(['pausedAt' => new \DateTimeImmutable('-1 hour')]);

        self::assertNull($this->handle($task->getId()));
        self::assertSame([], $this->logs($task->getId()));
    }

    public function testItSkipsAnUnknownTask(): void
    {
        self::assertNull($this->handle(999999));
    }

    public function testItSkipsATaskAlreadyRunning(): void
    {
        $task = BackupTaskFactory::createOne();
        $lock = $this->lockFactory()->createLock(BackupRunService::taskLockName($task));
        self::assertTrue($lock->acquire());

        try {
            self::assertNull($this->handle($task->getId()));
        } finally {
            $lock->release();
        }
        self::assertSame([], $this->logs($task->getId()));
    }

    public function testItSkipsATaskWhenAnotherOneRunsOnTheSameServer(): void
    {
        $running = BackupTaskFactory::createOne();
        $task = BackupTaskFactory::createOne(['remoteServer' => $running->getRemoteServer()]);
        $lock = $this->lockFactory()->createLock('backup-server-'.$running->getRemoteServer()?->getId());
        self::assertTrue($lock->acquire());

        try {
            self::assertNull($this->handle($task->getId()));
            self::assertNotNull($this->handle(BackupTaskFactory::createOne()->getId()), 'Un autre serveur n\'est pas bloqué.');
        } finally {
            $lock->release();
        }
        self::assertSame([], $this->logs($task->getId()));
        self::assertTrue($this->lockFactory()->createLock(BackupRunService::taskLockName($task))->acquire(), 'Le verrou de la tâche est libéré.');
    }

    private function handle(?int $id): ?\App\BackupEngine\Model\BackupResult
    {
        return self::getContainer()->get(RunBackupTaskHandler::class)(new RunBackupTask((int) $id));
    }

    /**
     * @return list<BackupTaskLog>
     */
    private function logs(?int $taskId): array
    {
        /** @var list<BackupTaskLog> */
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(BackupTaskLog::class)->findBy(['backupTask' => $taskId]);
    }

    private function lockFactory(): LockFactory
    {
        return self::getContainer()->get(LockFactory::class);
    }
}
