<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RunDueBackupTasks;
use App\Service\BackupRunService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RunDueBackupTasksHandler
{
    public function __construct(
        private BackupRunService $backupRunService,
    ) {
    }

    public function __invoke(RunDueBackupTasks $message): void
    {
        $this->backupRunService->runDueTasks($message->minute);
    }
}
