<?php

declare(strict_types=1);

namespace App\Backup;

use App\Entity\BackupTask;
use App\Mercure\LiveUpdates;
use App\Message\RunBackupTask;
use App\Repository\BackupTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Lancement à la demande d'une tâche (bouton, API, webhook) : markAsRunning() puis run()
 * dans Laravel. La tâche passe « en cours » avant l'envoi du message : avec la date du
 * dernier signe de vie, RunDueBackupTasksHandler la remet à « prête » si le worker ne la
 * lance pas.
 */
final readonly class ManualRun
{
    public function __construct(
        private BackupTaskRepository $tasks,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private LiveUpdates $liveUpdates,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Raison du refus, dans l'ordre des contrôles de RunBackupTaskController, ou null.
     */
    public function refusal(BackupTask $task): ?string
    {
        return match (true) {
            $task->isPaused() => 'The backup task is currently paused and cannot be executed.',
            $this->tasks->isAnotherTaskRunningOnSameServer($task) => 'Another task is currently running on the same remote server. Please try again later.',
            BackupTask::STATUS_RUNNING === $task->getStatus() => 'The backup task is already running.',
            default => null,
        };
    }

    public function start(BackupTask $task): void
    {
        $task->setStatus(BackupTask::STATUS_RUNNING)->setLastScriptUpdateAt($this->clock->now());
        $this->entityManager->flush();
        $this->liveUpdates->backupTaskStatusChanged($task);
        $this->bus->dispatch(new RunBackupTask((int) $task->getId()));
    }
}
