<?php

declare(strict_types=1);

namespace App\Command;

use App\Manager\BackupDestinationManager;
use App\Service\Connection\ConnectionCheckService;
use App\Entity\BackupDestination;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vanguard:validate-s3-connection', description: 'Validates connectivity to the specified S3 bucket.')]
final readonly class ValidateS3ConnectionCommand
{
    public function __construct(
        private BackupDestinationManager $backupDestinationManager,
        private ConnectionCheckService $connectionCheckService,
    ) {
    }

    /**
     * Code de sortie 1 en cas d'échec : Laravel rendait toujours 0.
     */
    public function __invoke(SymfonyStyle $io, #[Argument('Backup destination ID')] int $id): int
    {
        $destination = $this->backupDestinationManager->find($id);
        if (null === $destination) {
            $io->error('The backup destination does not exist.');

            return 1;
        }
        if (!\in_array($destination->getType(), [BackupDestination::TYPE_S3, BackupDestination::TYPE_CUSTOM_S3, BackupDestination::TYPE_DO_SPACES], true)) {
            $io->error('Backup destination is not an S3 connection.');

            return 1;
        }
        if (!$this->connectionCheckService->checkBackupDestination($destination)) {
            $io->error('Connection failed.');

            return 1;
        }
        $io->success('Connection successful.');

        return 0;
    }
}
