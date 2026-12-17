<?php

declare(strict_types=1);

namespace App\Backup;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Repository\BackupTaskRepository;

/**
 * Prochaines exécutions des tâches d'un utilisateur (LoadScheduledBackupTasksAction) :
 * tâches qui ne sont pas en pause, triées, 20 au plus. Laravel listait les tâches de tous
 * les utilisateurs : seules les siennes sont listées.
 */
final readonly class UpcomingBackupTasks
{
    private const int LIMIT = 20;

    public function __construct(
        private BackupTaskRepository $tasks,
        private BackupTaskSchedule $schedule,
    ) {
    }

    /**
     * @return list<array{task: BackupTask, nextRun: \DateTimeImmutable}> heure dans le fuseau de l'utilisateur
     */
    public function forUser(User $user, \DateTimeImmutable $now): array
    {
        $timezone = new \DateTimeZone($user->getTimezone());
        $upcoming = [];
        foreach ($this->tasks->findBy(['user' => $user, 'pausedAt' => null], ['id' => 'ASC']) as $task) {
            $nextRun = $this->schedule->nextRunAfter($task, $now)?->setTimezone($timezone);
            if ($nextRun instanceof \DateTimeImmutable) {
                $upcoming[] = ['task' => $task, 'nextRun' => $nextRun];
            }
        }
        usort($upcoming, static fn (array $a, array $b): int => $a['nextRun'] <=> $b['nextRun']);

        return \array_slice($upcoming, 0, self::LIMIT);
    }
}
