<?php

declare(strict_types=1);

namespace App\Service\Backup;

use App\Service\Mercure\LiveUpdateService;
use App\Service\BackupRunService;
use App\Manager\BackupTaskManager;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskDataManager;
use App\BackupEngine\BackupEngine;
use App\BackupEngine\Model\BackupResult;
use App\Entity\BackupTask;
use App\Entity\BackupTaskData;
use App\Entity\BackupTaskLog;
use App\Notification\BackupTaskNotifier;
use Symfony\Component\Clock\ClockInterface;

/**
 * Lance une tâche de sauvegarde et tient sa trace en base, comme AbstractBackupTask::handle()
 * dans Laravel : statut, journal, dates et durée. Envoie ensuite le mail d'échec et les
 * notifications.
 */
final readonly class BackupRunnerService
{
    public function __construct(
        private BackupEngine $engine,
        private BackupRequestFactory $backupRequestFactory,
        private BackupTaskManager $backupTaskManager,
        private BackupTaskLogManager $backupTaskLogManager,
        private BackupTaskDataManager $backupTaskDataManager,
        private ClockInterface $clock,
        private BackupTaskNotifier $notifier,
        private LiveUpdateService $liveUpdateService,
    ) {
    }

    /**
     * @param \Closure(): void|null $heartbeat appelé à chaque signe de vie de la sauvegarde
     *                                       (prolonge les verrous de BackupRunService)
     */
    public function run(BackupTask $task, ?\Closure $heartbeat = null): BackupResult
    {
        $task->setLastScriptUpdateAt($this->clock->now());
        $log = new BackupTaskLog();
        $log->setBackupTask($task);
        $log->setOutput('');
        $task->setStatus(BackupTask::STATUS_RUNNING);
        $this->backupTaskLogManager->save($log);
        $this->liveUpdateService->backupTaskLogCreated($log);
        $this->liveUpdateService->backupTaskStatusChanged($task);

        try {
            $result = $this->engine->run($this->backupRequestFactory->create($task), new TaskLogObserver($task, $log, $this->backupTaskManager, $this->clock, $this->liveUpdateService, $heartbeat));
        } finally {
            $task->setStatus(BackupTask::STATUS_READY);
            $this->backupTaskManager->flush();
            $this->liveUpdateService->backupTaskStatusChanged($task);
        }

        $now = $this->clock->now();
        if ($result->successful) {
            $log->setSuccessfulAt($now);
        }
        $log->setFinishedAt($now);
        $task->setLastRunAt($now);
        $task->setLastScriptUpdateAt(null);
        $data = new BackupTaskData();
        $data->setBackupTask($task);
        $data->setDuration((string) $result->duration);
        $data->setSize($result->size);
        $this->backupTaskDataManager->save($data);

        $this->notifier->backupFinished($log, $result);

        return $result;
    }
}
