<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Backup\BackupTaskSchedule;
use App\BackupEngine\EngineSettings;
use App\Entity\BackupTask;
use App\Message\RunBackupTask;
use App\Message\RunDueBackupTasks;
use App\Repository\BackupTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Choisit les tâches prévues à la minute reçue et envoie leur sauvegarde sur le transport
 * « backups ». Remet aussi à « prête » les tâches restées « en cours » après l'arrêt de
 * leur worker (vanguard:reset-inoperative-backup-tasks dans Laravel).
 */
#[AsMessageHandler]
final readonly class RunDueBackupTasksHandler
{
    /**
     * Une minute rattrapée plus tard que ce délai est ignorée : après un long arrêt, les
     * sauvegardes manquées ne partent pas toutes en même temps.
     */
    public const string MAXIMUM_DELAY = '1 hour';

    /**
     * Délai ajouté à la durée maximale d'une sauvegarde avant de considérer une tâche
     * comme bloquée (backup.timeout_margin dans Laravel).
     */
    public const int TIMEOUT_MARGIN = 300;

    public function __construct(
        private BackupTaskRepository $tasks,
        private BackupTaskSchedule $schedule,
        private MessageBusInterface $bus,
        private EntityManagerInterface $entityManager,
        private LockFactory $lockFactory,
        private EngineSettings $engineSettings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RunDueBackupTasks $message): void
    {
        $now = $this->clock->now();
        if ($message->minute < $now->modify('-'.self::MAXIMUM_DELAY)) {
            $this->logger->warning('Scheduled minute {minute} skipped: it is more than {delay} late.', ['minute' => $message->minute->format(\DATE_ATOM), 'delay' => self::MAXIMUM_DELAY]);

            return;
        }

        $this->resetStuckTasks($now);
        foreach ($this->tasks->findSchedulable() as $task) {
            if (!$this->schedule->isDueAt($task, $message->minute)) {
                continue;
            }
            if (BackupTask::FREQUENCY_WEEKLY === $task->getFrequency()) {
                // Lu par Laravel en cas de retour arrière.
                $task->setLastScheduledWeeklyRunAt($now);
                $this->entityManager->flush();
            }
            $this->bus->dispatch(new RunBackupTask((int) $task->getId()));
            $this->logger->info('Dispatching job for task {label}.', ['label' => $task->getLabel(), 'task' => $task->getId()]);
        }
    }

    /**
     * Une tâche est bloquée si elle n'a pas donné signe de vie depuis la durée maximale
     * d'une sauvegarde, et si aucun worker ne tient son verrou.
     */
    private function resetStuckTasks(\DateTimeImmutable $now): void
    {
        $limit = $now->modify(\sprintf('-%d seconds', $this->engineSettings->longCommandTimeout + self::TIMEOUT_MARGIN));
        foreach ($this->tasks->findRunningWithoutUpdateSince($limit) as $task) {
            $lock = $this->lockFactory->createLock(RunBackupTaskHandler::taskLockName($task));
            if (!$lock->acquire()) {
                continue;
            }
            try {
                $task->setStatus(BackupTask::STATUS_READY);
                $task->setLastScriptUpdateAt(null);
                $this->entityManager->flush();
                $this->logger->warning('Resetting backup task with ID {id}.', ['id' => $task->getId()]);
            } finally {
                $lock->release();
            }
        }
    }
}
