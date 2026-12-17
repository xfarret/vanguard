<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\BackupEngine\Model\BackupResult;
use App\Manager\BackupTaskManager;
use App\Message\RunBackupTask;
use App\Service\BackupRunService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RunBackupTaskHandler
{
    public function __construct(
        private BackupTaskManager $backupTaskManager,
        private BackupRunService $backupRunService,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return BackupResult|null null quand la sauvegarde n'a pas été lancée
     */
    public function __invoke(RunBackupTask $message): ?BackupResult
    {
        $task = $this->backupTaskManager->find($message->backupTaskId);
        if (null === $task) {
            $this->logger->warning('Backup task {id} no longer exists, skipping run.', ['id' => $message->backupTaskId]);

            return null;
        }

        return $this->backupRunService->run($task);
    }
}
