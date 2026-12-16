<?php

declare(strict_types=1);

namespace App\Command;

use App\LaravelImport\ImportStep;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Reprend les données d'une base Laravel pour Symfony. Rejouable : lancée sur chaque
 * nouvelle copie locale (bin/refresh-local-db), puis une fois en production à la bascule.
 */
#[AsCommand(name: 'app:import-from-laravel', description: 'Reprend les données de la base Laravel (rejouable)')]
final readonly class ImportFromLaravelCommand
{
    /**
     * @param iterable<ImportStep> $steps
     */
    public function __construct(
        #[AutowireIterator(ImportStep::TAG)]
        private iterable $steps,
        private Connection $connection,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Affiche ce qui serait fait, sans rien écrire')]
        bool $dryRun = false,
    ): int {
        $io->title('Reprise des données Laravel'.($dryRun ? ' (simulation)' : ''));
        $failed = false;
        foreach ($this->steps as $step) {
            $io->section($step->getDescription());
            $this->connection->beginTransaction();
            try {
                $errors = $step->run($io, $dryRun);
                $this->connection->commit();
            } catch (\Throwable $e) {
                $this->connection->rollBack();
                $errors = [$e->getMessage()];
            }
            if ([] !== $errors) {
                $failed = true;
                $io->error($errors);
            }
        }
        if ($failed) {
            $io->error('La reprise a rencontré des erreurs.');

            return Command::FAILURE;
        }
        $io->success('Reprise terminée.');

        return Command::SUCCESS;
    }
}
