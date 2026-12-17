<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\BackupRunService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'app:backup:check-overdue', description: 'Signale les tâches sans sauvegarde réussie depuis leur dernière exécution prévue')]
#[AsCronTask('30 * * * *')]
final readonly class CheckOverdueBackupsCommand
{
    public function __construct(
        private BackupRunService $backupRunService,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->writeln(\sprintf('%d tâche(s) en retard.', $this->backupRunService->reportOverdueTasks()));

        return 0;
    }
}
