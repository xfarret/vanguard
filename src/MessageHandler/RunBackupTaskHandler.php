<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Backup\BackupTaskRunner;
use App\BackupEngine\EngineSettings;
use App\BackupEngine\Model\BackupResult;
use App\Entity\BackupTask;
use App\Message\RunBackupTask;
use App\Repository\BackupTaskRepository;
use App\Repository\UserSuspensionRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Lance une sauvegarde, avec les conditions de BackupTask::run() dans Laravel : compte de
 * l'utilisateur suspendu, tâche en pause, autre sauvegarde en cours sur le même serveur.
 * Dans ces cas, la sauvegarde est abandonnée et journalisée, sans nouvel essai.
 *
 * Deux verrous, prolongés à chaque étape de la sauvegarde : un par tâche (deux
 * exécutions de la même tâche ne se chevauchent pas) et un par serveur distant.
 */
#[AsMessageHandler]
final readonly class RunBackupTaskHandler
{
    public function __construct(
        private BackupTaskRepository $tasks,
        private UserSuspensionRepository $suspensions,
        private BackupTaskRunner $runner,
        private LockFactory $lockFactory,
        private EngineSettings $engineSettings,
        private LoggerInterface $logger,
    ) {
    }

    public static function taskLockName(BackupTask $task): string
    {
        return 'backup-task-'.$task->getId();
    }

    /**
     * @return BackupResult|null null quand la sauvegarde n'a pas été lancée
     */
    public function __invoke(RunBackupTask $message): ?BackupResult
    {
        $task = $this->tasks->find($message->backupTaskId);
        if (null === $task) {
            $this->logger->warning('Backup task {id} no longer exists, skipping run.', ['id' => $message->backupTaskId]);

            return null;
        }
        if ($this->suspensions->hasSuspendedAccount($task->getUser())) {
            $this->logger->warning('Cannot run backup tasks for this user as they have a disabled account.', ['task' => $task->getId()]);

            return null;
        }
        if ($task->isPaused()) {
            $this->logger->debug('Task {id} is paused, skipping run.', ['id' => $task->getId()]);

            return null;
        }

        $ttl = (float) ($this->engineSettings->longCommandTimeout + RunDueBackupTasksHandler::TIMEOUT_MARGIN);
        $taskLock = $this->lockFactory->createLock(self::taskLockName($task), $ttl);
        if (!$taskLock->acquire()) {
            $this->logger->info('Task {id} is already running, skipping run.', ['id' => $task->getId()]);

            return null;
        }
        $serverLock = $this->lockFactory->createLock('backup-server-'.$task->getRemoteServer()?->getId(), $ttl);
        if (!$serverLock->acquire()) {
            $taskLock->release();
            $this->logger->info('Another task is running on the same remote server, skipping run for task {id} for now.', ['id' => $task->getId()]);

            return null;
        }

        try {
            return $this->runner->run($task, static function () use ($taskLock, $serverLock): void {
                $taskLock->refresh();
                $serverLock->refresh();
            });
        } finally {
            $serverLock->release();
            $taskLock->release();
        }
    }
}
