<?php

declare(strict_types=1);

namespace App\Scheduler;

use App\Message\RunDueBackupTasks;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Scheduler\Trigger\CallbackMessageProvider;

/**
 * Remplace vanguard:execute-scheduled-backup-tasks, lancée chaque minute par Laravel.
 * Le planning reste dans backup_tasks : ce schedule ne fait que donner l'heure. Il est
 * stateful (config/packages/scheduler.yaml) : les minutes manquées pendant un arrêt du
 * worker sont rattrapées.
 */
#[AsSchedule('backups')]
final class BackupSchedule implements ScheduleProviderInterface
{
    private ?Schedule $schedule = null;

    public function getSchedule(): Schedule
    {
        return $this->schedule ??= new Schedule()->add(RecurringMessage::cron(
            '* * * * *',
            new CallbackMessageProvider(
                static fn (MessageContext $context): array => [new RunDueBackupTasks($context->triggeredAt)],
                'run-due-backup-tasks',
                'Lance les sauvegardes prévues à cette minute',
            ),
            'UTC',
        ));
    }
}
