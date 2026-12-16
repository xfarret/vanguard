<?php

declare(strict_types=1);

namespace App\Command;

use App\Message\RunBackupTask;
use App\MessageHandler\RunBackupTaskHandler;
use App\Repository\BackupTaskRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lance une sauvegarde tout de suite, dans ce processus, sans passer par le transport
 * « backups ». Mêmes conditions et mêmes verrous que la sauvegarde planifiée.
 */
#[AsCommand(name: 'app:backup:run', description: 'Lance une tâche de sauvegarde et affiche son journal')]
final readonly class RunBackupTaskCommand
{
    public function __construct(
        private BackupTaskRepository $tasks,
        private RunBackupTaskHandler $handler,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Identifiant de la tâche')] int $id): int
    {
        $task = $this->tasks->find($id);
        if (null === $task) {
            $io->error(\sprintf('La tâche %d n\'existe pas.', $id));

            return Command::FAILURE;
        }

        $result = ($this->handler)(new RunBackupTask($id));
        if (!$result instanceof \App\BackupEngine\Model\BackupResult) {
            $io->error('La sauvegarde n\'a pas été lancée : compte suspendu, tâche en pause ou autre sauvegarde en cours sur le serveur (détail avec -v).');

            return Command::FAILURE;
        }
        $io->write($result->output);
        if (!$result->successful) {
            $io->error('La sauvegarde a échoué.');

            return Command::FAILURE;
        }
        $io->success(\sprintf('Sauvegarde envoyée : %s (%s octets).', $result->fileName, number_format((float) $result->size, 0, ',', ' ')));

        return Command::SUCCESS;
    }
}
