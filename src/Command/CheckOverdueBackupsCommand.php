<?php

declare(strict_types=1);

namespace App\Command;

use App\Backup\BackupTaskSchedule;
use App\BackupEngine\EngineSettings;
use App\MessageHandler\RunDueBackupTasksHandler;
use App\Repository\BackupTaskLogRepository;
use App\Repository\BackupTaskRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Signale les tâches sans sauvegarde réussie depuis leur dernière exécution prévue. Le
 * message est journalisé en erreur, donc envoyé à Sentry. Laravel n'avait pas cette alerte :
 * elle remplace la surveillance des files dans Horizon.
 */
#[AsCommand(name: 'app:backup:check-overdue', description: 'Signale les tâches sans sauvegarde réussie depuis leur dernière exécution prévue')]
#[AsCronTask('30 * * * *')]
final readonly class CheckOverdueBackupsCommand
{
    public function __construct(
        private BackupTaskRepository $tasks,
        private BackupTaskLogRepository $logs,
        private BackupTaskSchedule $schedule,
        private EngineSettings $engineSettings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        // Une sauvegarde partie à l'heure prévue peut durer jusqu'au timeout.
        $grace = $this->engineSettings->longCommandTimeout + RunDueBackupTasksHandler::TIMEOUT_MARGIN;
        $before = $this->clock->now()->modify(\sprintf('-%d seconds', $grace));
        $lastSuccess = $this->logs->lastSuccessByTask();
        $overdue = 0;

        foreach ($this->tasks->findBy(['pausedAt' => null], ['id' => 'ASC']) as $task) {
            $expected = $this->schedule->previousRunBefore($task, $before);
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

        $io->writeln(\sprintf('%d tâche(s) en retard.', $overdue));

        return 0;
    }
}
