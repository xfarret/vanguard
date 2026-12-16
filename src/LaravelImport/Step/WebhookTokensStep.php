<?php

declare(strict_types=1);

namespace App\LaravelImport\Step;

use App\Entity\BackupTask;
use App\LaravelImport\ImportStep;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Donne un jeton de webhook aux tâches qui n'en ont pas.
 *
 * Laravel créait le jeton à la lecture de la tâche (événement « retrieved »). Symfony
 * le crée à l'enregistrement d'une nouvelle tâche, et cette étape complète l'existant.
 */
#[AsTaggedItem(priority: 90)]
final readonly class WebhookTokensStep implements ImportStep
{
    public function __construct(private Connection $connection)
    {
    }

    public function getDescription(): string
    {
        return 'Jetons de webhook des tâches';
    }

    public function run(SymfonyStyle $io, bool $dryRun): array
    {
        $ids = $this->connection->fetchFirstColumn("SELECT id FROM backup_tasks WHERE webhook_token IS NULL OR webhook_token = '' ORDER BY id");
        if (!$dryRun) {
            foreach ($ids as $id) {
                do {
                    $token = BackupTask::generateWebhookToken();
                } while (false !== $this->connection->fetchOne('SELECT 1 FROM backup_tasks WHERE webhook_token = ?', [$token]));
                $this->connection->update('backup_tasks', ['webhook_token' => $token], ['id' => $id]);
            }
        }
        $io->writeln(\sprintf('%d tâche(s) sans jeton, complétée(s).', \count($ids)));

        return [];
    }
}
