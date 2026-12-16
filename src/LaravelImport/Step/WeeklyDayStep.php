<?php

declare(strict_types=1);

namespace App\LaravelImport\Step;

use App\Entity\BackupTask;
use App\LaravelImport\ImportStep;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Donne un jour fixe aux tâches hebdomadaires. Laravel ne stockait pas de jour : la
 * tâche partait à son heure dès que sa dernière exécution datait de la semaine
 * précédente. Le jour retenu est celui de la dernière exécution planifiée, sinon de la
 * dernière sauvegarde, sinon de la création de la tâche (en UTC, comme les heures).
 */
#[AsTaggedItem(priority: 70)]
final readonly class WeeklyDayStep implements ImportStep
{
    public function __construct(private Connection $connection)
    {
    }

    public function getDescription(): string
    {
        return 'Jour fixe des tâches hebdomadaires';
    }

    public function run(SymfonyStyle $io, bool $dryRun): array
    {
        $where = 'frequency = :weekly AND weekly_day IS NULL';
        $parameters = ['weekly' => BackupTask::FREQUENCY_WEEKLY];
        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM backup_tasks WHERE '.$where, $parameters);
        if (!$dryRun) {
            $this->connection->executeStatement(
                'UPDATE backup_tasks SET weekly_day = EXTRACT(DOW FROM COALESCE(last_scheduled_weekly_run_at, last_run_at, created_at, CURRENT_TIMESTAMP))::smallint WHERE '.$where,
                $parameters,
            );
        }
        $io->writeln(\sprintf('%d tâche(s) hebdomadaire(s) sans jour, complétée(s).', $count));

        return [];
    }
}
