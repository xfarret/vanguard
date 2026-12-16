<?php

declare(strict_types=1);

namespace App\Command;

use App\Backup\BackupTaskRunner;
use App\Repository\BackupTaskRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lance une sauvegarde tout de suite, sans passer par la file d'attente. Sert à tester le
 * moteur tant que l'orchestrateur et les workers ne sont pas portés.
 */
#[AsCommand(name: 'app:backup:run', description: 'Lance une tâche de sauvegarde et affiche son journal')]
final readonly class RunBackupTaskCommand
{
    public function __construct(
        private BackupTaskRepository $tasks,
        private BackupTaskRunner $runner,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Identifiant de la tâche')] int $id): int
    {
        $task = $this->tasks->find($id);
        if (null === $task) {
            $io->error(\sprintf('La tâche %d n\'existe pas.', $id));

            return Command::FAILURE;
        }

        $result = $this->runner->run($task);
        $io->write($result->output);
        if (!$result->successful) {
            $io->error('La sauvegarde a échoué.');

            return Command::FAILURE;
        }
        $io->success(\sprintf('Sauvegarde envoyée : %s (%s octets).', $result->fileName, number_format((float) $result->size, 0, ',', ' ')));

        return Command::SUCCESS;
    }
}
