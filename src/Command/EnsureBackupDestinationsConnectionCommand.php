<?php

declare(strict_types=1);

namespace App\Command;

use App\Connection\ConnectionChecks;
use App\Message\CheckBackupDestinationConnection;
use App\Repository\BackupDestinationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Un contrôle par destination S3 ou SFTP, sur le transport async. Laravel déclarait
 * « twiceDaily(2, 14)->everySixHours() » : la seconde méthode remplace la première, le
 * contrôle a lieu toutes les six heures.
 */
#[AsCommand(name: 'vanguard:ensure-connection-to-backup-destinations', description: 'Ensure connectivity to available backup destinations.')]
#[AsCronTask('0 */6 * * *')]
final readonly class EnsureBackupDestinationsConnectionCommand
{
    public function __construct(
        private BackupDestinationRepository $destinations,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->info('Checking connection to eligible backup destinations...');

        $destinations = $this->destinations->findBy([], ['id' => 'ASC']);
        if ([] === $destinations) {
            $io->info('No backup destinations found.');

            return 0;
        }

        $dispatched = 0;
        foreach ($destinations as $destination) {
            if (!ConnectionChecks::supportsBackupDestination($destination)) {
                continue;
            }
            $io->writeln('Dispatching job for backup destination ID: '.$destination->getId());
            $this->bus->dispatch(new CheckBackupDestinationConnection((int) $destination->getId()));
            ++$dispatched;
        }
        if (0 === $dispatched) {
            $io->info('No eligible backup destinations found.');
        }

        return 0;
    }
}
