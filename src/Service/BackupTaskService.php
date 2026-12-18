<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Backup\BackupScheduleService;
use App\Service\Mercure\LiveUpdateService;
use App\Entity\BackupTask;
use App\Entity\NotificationStream;
use App\Entity\User;
use App\Form\BackupTaskData;
use App\Helper\ScheduleHelper;
use App\Manager\BackupDestinationManager;
use App\Manager\BackupTaskManager;
use App\Manager\RemoteServerManager;
use App\Message\RunBackupTask;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

readonly class BackupTaskService
{
    private const int UPCOMING_LIMIT = 20;

    public function __construct(
        private BackupTaskManager $backupTaskManager,
        private BackupDestinationManager $backupDestinationManager,
        private RemoteServerManager $remoteServerManager,
        private BackupScheduleService $backupScheduleService,
        private MessageBusInterface $bus,
        private LiveUpdateService $liveUpdateService,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Raison du refus d'un lancement par l'API ou le webhook, dans l'ordre des contrôles de
     * RunBackupTaskController, ou null.
     */
    public function getRunRefusal(BackupTask $task): ?string
    {
        return match (true) {
            $task->isPaused() => 'The backup task is currently paused and cannot be executed.',
            $this->backupTaskManager->isAnotherTaskRunningOnSameServer($task) => 'Another task is currently running on the same remote server. Please try again later.',
            BackupTask::STATUS_RUNNING === $task->getStatus() => 'The backup task is already running.',
            default => null,
        };
    }

    /**
     * Raison pour laquelle le bouton de lancement est désactivé (run-task-button.blade.php).
     */
    public function getRunBlocker(BackupTask $task): ?string
    {
        return match (true) {
            BackupTask::STATUS_RUNNING === $task->getStatus() => 'Task is running',
            $task->isPaused() => 'Task is disabled',
            $this->backupTaskManager->isAnotherTaskRunningOnSameServer($task) => 'Another task is running on the same remote server',
            $task->getRemoteServer()?->getMarkedForDeletionAt() instanceof \DateTimeImmutable => 'Remote server is marked for deletion',
            default => null,
        };
    }

    /**
     * Lancement à la demande (bouton, API, webhook) : markAsRunning() puis run() dans
     * Laravel. La tâche passe « en cours » avant l'envoi du message : avec la date du
     * dernier signe de vie, BackupRunService la remet à « prête » si le worker ne la
     * lance pas.
     */
    public function start(BackupTask $task): void
    {
        $task->setStatus(BackupTask::STATUS_RUNNING)->setLastScriptUpdateAt($this->clock->now());
        $this->backupTaskManager->flush();
        $this->liveUpdateService->backupTaskStatusChanged($task);
        $this->bus->dispatch(new RunBackupTask((int) $task->getId()));
    }

    public function startFromWebhook(BackupTask $task): void
    {
        $task->setRunWebhookLastUsedAt($this->clock->now());
        $this->start($task);
    }

    /**
     * @return bool la tâche est en pause après l'appel
     */
    public function togglePause(BackupTask $task): bool
    {
        $paused = !$task->isPaused();
        $task->setPausedAt($paused ? $this->clock->now() : null);
        $this->backupTaskManager->flush();

        return $paused;
    }

    /**
     * @return bool la tâche est épinglée après l'appel
     */
    public function toggleFavourite(BackupTask $task): bool
    {
        $pinned = !$task->getFavouritedAt() instanceof \DateTimeImmutable;
        $task->setFavouritedAt($pinned ? $this->clock->now() : null);
        $this->backupTaskManager->flush();

        return $pinned;
    }

    public function regenerateWebhookToken(BackupTask $task): void
    {
        $task->setWebhookToken(BackupTask::generateWebhookToken());
        $this->backupTaskManager->flush();
    }

    /**
     * Données d'une nouvelle tâche : le premier serveur, la destination préférée ou la
     * première.
     */
    public function newTaskData(User $user): BackupTaskData
    {
        $data = new BackupTaskData($user->getTimezone());
        $data->remoteServer = $this->remoteServerManager->findFirstActiveForUser($user);
        $data->backupDestination = $user->getPreferredBackupDestination() ?? $this->backupDestinationManager->findFirstForUser($user);

        return $data;
    }

    public function taskData(BackupTask $task, User $user): BackupTaskData
    {
        return BackupTaskData::fromEntity($task, $user->getTimezone(), $this->backupTaskManager->tagsOf($task));
    }

    public function create(User $user, BackupTaskData $data): BackupTask
    {
        $task = new BackupTask()->setUser($user)->setStatus(BackupTask::STATUS_READY);
        $this->save($task, $data);

        return $task;
    }

    public function update(BackupTask $task, BackupTaskData $data): void
    {
        $this->save($task, $data);
    }

    /**
     * Fréquence et heure de la tâche dans le fuseau de l'utilisateur, pour préremplir une copie.
     *
     * @return array{frequency: string, time: string}
     */
    public function localSchedule(BackupTask $task, User $user): array
    {
        $time = $task->getTimeToRunAt();

        return [
            'frequency' => $task->getFrequency() ?? BackupTask::FREQUENCY_DAILY,
            'time' => null !== $time && 1 === preg_match('/^\d{1,2}:\d{2}$/', $time)
                ? ScheduleHelper::fromUtc($time, null, $user->getTimezone(), $this->clock->now())['time']
                : '00:00',
        ];
    }

    /**
     * Copie non enregistrée, avec l'heure saisie dans le fuseau de l'utilisateur. Un jour
     * hebdomadaire est repris de la tâche copiée, sinon celui d'aujourd'hui.
     */
    public function buildCopy(BackupTask $original, User $user, ?string $label, string $frequency, string $localTime): BackupTask
    {
        $timezone = $user->getTimezone();
        $now = $this->clock->now();
        $weekday = null;
        if (BackupTask::FREQUENCY_WEEKLY === $frequency) {
            $originalTime = $original->getTimeToRunAt();
            $weekday = null !== $original->getWeeklyDay() && null !== $originalTime
                ? ScheduleHelper::fromUtc($originalTime, $original->getWeeklyDay(), $timezone, $now)['weekday']
                : (int) $now->setTimezone(new \DateTimeZone($timezone))->format('w');
        }
        $utc = ScheduleHelper::toUtc($localTime, $weekday, $timezone, $now);

        return $original->copy()
            ->setLabel(null !== $label && '' !== $label ? $label : $original->getLabel().' (Copy)')
            ->setFrequency($frequency)
            ->setTimeToRunAt($utc['time'])
            ->setWeeklyDay($utc['weekday'])
            ->setCustomCronExpression(null);
    }

    /**
     * Enregistre la copie avec les flux et les tags de la tâche d'origine.
     */
    public function saveCopy(BackupTask $copy, BackupTask $original): void
    {
        foreach ($original->getNotificationStreams() as $stream) {
            $copy->addNotificationStream($stream);
        }
        $this->backupTaskManager->save($copy);
        $this->backupTaskManager->syncTags($copy, $this->backupTaskManager->tagsOf($original));
    }

    /**
     * Prochaines exécutions des tâches d'un utilisateur (LoadScheduledBackupTasksAction) :
     * tâches qui ne sont pas en pause, triées, 20 au plus. Laravel listait les tâches de tous
     * les utilisateurs : seules les siennes sont listées.
     *
     * @return list<array{task: BackupTask, nextRun: \DateTimeImmutable}> heure dans le fuseau de l'utilisateur
     */
    public function upcomingForUser(User $user, \DateTimeImmutable $now): array
    {
        $timezone = new \DateTimeZone($user->getTimezone());
        $upcoming = [];
        foreach ($this->backupTaskManager->findNotPausedForUser($user) as $task) {
            $nextRun = $this->backupScheduleService->nextRunAfter($task, $now)?->setTimezone($timezone);
            if ($nextRun instanceof \DateTimeImmutable) {
                $upcoming[] = ['task' => $task, 'nextRun' => $nextRun];
            }
        }
        usort($upcoming, static fn (array $a, array $b): int => $a['nextRun'] <=> $b['nextRun']);

        return \array_slice($upcoming, 0, self::UPCOMING_LIMIT);
    }

    private function save(BackupTask $task, BackupTaskData $data): void
    {
        $data->applyTo($task);

        $selected = array_map(static fn (NotificationStream $stream): ?int => $stream->getId(), $data->notificationStreams);
        foreach ($task->getNotificationStreams() as $stream) {
            if (!\in_array($stream->getId(), $selected, true)) {
                $task->removeNotificationStream($stream);
            }
        }
        foreach ($data->notificationStreams as $stream) {
            $task->addNotificationStream($stream);
        }

        $this->backupTaskManager->save($task);
        $this->backupTaskManager->syncTags($task, $data->tags);
    }
}
