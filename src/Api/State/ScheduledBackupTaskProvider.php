<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\Resource\ResourceList;
use App\Api\Resource\ScheduledBackupTaskResource;
use App\Api\Resource\UserDates;
use App\Backup\BackupTaskSchedule;
use App\Repository\BackupTaskRepository;
use Symfony\Component\Clock\ClockInterface;

/**
 * LoadScheduledBackupTasksAction : prochaine exécution des tâches qui ne sont pas en
 * pause, triées, 20 au plus. L'heure suit le planning de Symfony (BackupTaskSchedule).
 *
 * @implements ProviderInterface<ResourceList<ScheduledBackupTaskResource>>
 */
final readonly class ScheduledBackupTaskProvider implements ProviderInterface
{
    private const int LIMIT = 20;

    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskRepository $tasks,
        private BackupTaskSchedule $schedule,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ResourceList
    {
        $user = $this->lookup->user();
        $now = $this->clock->now();
        $timezone = new \DateTimeZone($user->getTimezone());
        $upcoming = [];
        foreach ($this->tasks->findBy(['user' => $user, 'pausedAt' => null], ['id' => 'ASC']) as $task) {
            $nextRun = $this->schedule->nextRunAfter($task, $now)?->setTimezone($timezone);
            if (null !== $nextRun) {
                $upcoming[] = [$nextRun, new ScheduledBackupTaskResource(
                    (int) $task->getId(),
                    $task->getLabel(),
                    ucfirst($task->getType()),
                    $nextRun->format(\DateTimeInterface::ATOM),
                    mb_ucfirst(UserDates::format($nextRun, $user, 'EEEE, d MMMM y HH:mm')),
                )];
            }
        }
        usort($upcoming, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return new ResourceList(array_column(\array_slice($upcoming, 0, self::LIMIT), 1));
    }
}
