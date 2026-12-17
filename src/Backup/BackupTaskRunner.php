<?php

declare(strict_types=1);

namespace App\Backup;

use App\BackupEngine\BackupEngine;
use App\BackupEngine\Model\BackupResult;
use App\Entity\BackupTask;
use App\Entity\BackupTaskData;
use App\Entity\BackupTaskLog;
use App\Mercure\LiveUpdates;
use App\Notification\BackupTaskNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Lance une tâche de sauvegarde et tient sa trace en base, comme AbstractBackupTask::handle()
 * dans Laravel : statut, journal, dates et durée. Envoie ensuite le mail d'échec et les
 * notifications.
 */
final readonly class BackupTaskRunner
{
    public function __construct(
        private BackupEngine $engine,
        private BackupRequestFactory $requestFactory,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private BackupTaskNotifier $notifier,
        private LiveUpdates $liveUpdates,
    ) {
    }

    /**
     * @param \Closure(): void|null $heartbeat appelé à chaque signe de vie de la sauvegarde
     *                                       (prolonge les verrous de RunBackupTaskHandler)
     */
    public function run(BackupTask $task, ?\Closure $heartbeat = null): BackupResult
    {
        $task->setLastScriptUpdateAt($this->clock->now());
        $log = new BackupTaskLog();
        $log->setBackupTask($task);
        $log->setOutput('');
        $task->setStatus(BackupTask::STATUS_RUNNING);
        $this->entityManager->persist($log);
        $this->entityManager->flush();
        $this->liveUpdates->backupTaskLogCreated($log);
        $this->liveUpdates->backupTaskStatusChanged($task);

        try {
            $result = $this->engine->run($this->requestFactory->create($task), new TaskLogObserver($task, $log, $this->entityManager, $this->clock, $this->liveUpdates, $heartbeat));
        } finally {
            $task->setStatus(BackupTask::STATUS_READY);
            $this->entityManager->flush();
            $this->liveUpdates->backupTaskStatusChanged($task);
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
        $this->entityManager->persist($data);
        $this->entityManager->flush();

        $this->notifier->backupFinished($log, $result);

        return $result;
    }
}
