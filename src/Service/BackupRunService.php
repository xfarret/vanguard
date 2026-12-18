<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Backup\BackupRunnerService;
use App\Service\Backup\BackupScheduleService;
use App\BackupEngine\EngineSettings;
use App\BackupEngine\Model\BackupResult;
use App\Entity\BackupTask;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use App\Manager\UserSuspensionManager;
use App\Message\RunBackupTask;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Exécution des sauvegardes : lancement par le worker, choix des tâches prévues à chaque
 * minute, tâches bloquées et tâches en retard.
 */
readonly class BackupRunService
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
        private BackupTaskManager $backupTaskManager,
        private BackupTaskLogManager $backupTaskLogManager,
        private UserSuspensionManager $userSuspensionManager,
        private BackupRunnerService $backupRunnerService,
        private BackupScheduleService $backupScheduleService,
        private LockFactory $lockFactory,
        private EngineSettings $engineSettings,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public static function taskLockName(BackupTask $task): string
    {
        return 'backup-task-'.$task->getId();
    }

    /**
     * Lance une sauvegarde, avec les conditions de BackupTask::run() dans Laravel : compte de
     * l'utilisateur suspendu, tâche en pause, autre sauvegarde en cours sur le même serveur.
     * Dans ces cas, la sauvegarde est abandonnée et journalisée, sans nouvel essai.
     *
     * Deux verrous, prolongés à chaque étape de la sauvegarde : un par tâche (deux
     * exécutions de la même tâche ne se chevauchent pas) et un par serveur distant.
     *
     * @return BackupResult|null null quand la sauvegarde n'a pas été lancée
     */
    public function run(BackupTask $task): ?BackupResult
    {
        if ($this->userSuspensionManager->hasSuspendedAccount($task->getUser())) {
            $this->logger->warning('Cannot run backup tasks for this user as they have a disabled account.', ['task' => $task->getId()]);

            return null;
        }
        if ($task->isPaused()) {
            $this->logger->debug('Task {id} is paused, skipping run.', ['id' => $task->getId()]);

            return null;
        }

        $ttl = (float) ($this->engineSettings->longCommandTimeout + self::TIMEOUT_MARGIN);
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
            return $this->backupRunnerService->run($task, static function () use ($taskLock, $serverLock): void {
                $taskLock->refresh();
                $serverLock->refresh();
            });
        } finally {
            $serverLock->release();
            $taskLock->release();
        }
    }

    /**
     * Choisit les tâches prévues à la minute reçue et envoie leur sauvegarde sur le transport
     * « backups ». Remet aussi à « prête » les tâches restées « en cours » après l'arrêt de
     * leur worker (vanguard:reset-inoperative-backup-tasks dans Laravel).
     */
    public function runDueTasks(\DateTimeImmutable $minute): void
    {
        $now = $this->clock->now();
        if ($minute < $now->modify('-'.self::MAXIMUM_DELAY)) {
            $this->logger->warning('Scheduled minute {minute} skipped: it is more than {delay} late.', ['minute' => $minute->format(\DATE_ATOM), 'delay' => self::MAXIMUM_DELAY]);

            return;
        }

        $this->resetStuckTasks($now);
        foreach ($this->backupTaskManager->findSchedulable() as $task) {
            if (!$this->backupScheduleService->isDueAt($task, $minute)) {
                continue;
            }
            if (BackupTask::FREQUENCY_WEEKLY === $task->getFrequency()) {
                // Lu par Laravel en cas de retour arrière.
                $task->setLastScheduledWeeklyRunAt($now);
                $this->backupTaskManager->flush();
            }
            $this->bus->dispatch(new RunBackupTask((int) $task->getId()));
            $this->logger->info('Dispatching job for task {label}.', ['label' => $task->getLabel(), 'task' => $task->getId()]);
        }
    }

    /**
     * Signale les tâches sans sauvegarde réussie depuis leur dernière exécution prévue. Le
     * message est journalisé en erreur, donc envoyé à Sentry. Laravel n'avait pas cette alerte :
     * elle remplace la surveillance des files dans Horizon.
     *
     * @return int nombre de tâches en retard
     */
    public function reportOverdueTasks(): int
    {
        // Une sauvegarde partie à l'heure prévue peut durer jusqu'au timeout.
        $grace = $this->engineSettings->longCommandTimeout + self::TIMEOUT_MARGIN;
        $before = $this->clock->now()->modify(\sprintf('-%d seconds', $grace));
        $lastSuccess = $this->backupTaskLogManager->lastSuccessByTask();
        $overdue = 0;

        foreach ($this->backupTaskManager->findNotPaused() as $task) {
            $expected = $this->backupScheduleService->previousRunBefore($task, $before);
            if (!$expected instanceof \DateTimeImmutable || $expected < $task->getCreatedAt()) {
                continue;
            }
            $last = $lastSuccess[(int) $task->getId()] ?? null;
            if (null !== $last && $last >= $expected) {
                continue;
            }
            ++$overdue;
            $this->logger->error('Backup task {id} ({label}) has had no successful backup since its run expected at {expected}.', [
                'id' => $task->getId(),
                'label' => $task->getLabel(),
                'expected' => $expected->format(\DATE_ATOM),
                'last_success' => $last?->format(\DATE_ATOM),
            ]);
        }

        return $overdue;
    }

    /**
     * Une tâche est bloquée si elle n'a pas donné signe de vie depuis la durée maximale
     * d'une sauvegarde, et si aucun worker ne tient son verrou.
     */
    private function resetStuckTasks(\DateTimeImmutable $now): void
    {
        $limit = $now->modify(\sprintf('-%d seconds', $this->engineSettings->longCommandTimeout + self::TIMEOUT_MARGIN));
        foreach ($this->backupTaskManager->findRunningWithoutUpdateSince($limit) as $task) {
            $lock = $this->lockFactory->createLock(self::taskLockName($task));
            if (!$lock->acquire()) {
                continue;
            }
            try {
                $task->setStatus(BackupTask::STATUS_READY);
                $task->setLastScriptUpdateAt(null);
                $this->backupTaskManager->flush();
                $this->logger->warning('Resetting backup task with ID {id}.', ['id' => $task->getId()]);
            } finally {
                $lock->release();
            }
        }
    }
}
