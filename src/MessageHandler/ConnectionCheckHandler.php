<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Manager\RemoteServerManager;
use App\Manager\BackupDestinationManager;
use App\Service\Connection\ConnectionCheckService;
use App\Message\CheckBackupDestinationConnection;
use App\Message\CheckRemoteServerConnection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Remplace CheckRemoteServerConnectionJob, CheckBackupDestinationsS3ConnectionJob et
 * CheckBackupDestinationSftpConnectionJob.
 */
final readonly class ConnectionCheckHandler
{
    public function __construct(
        private ConnectionCheckService $connectionCheckService,
        private RemoteServerManager $remoteServerManager,
        private BackupDestinationManager $backupDestinationManager,
    ) {
    }

    #[AsMessageHandler]
    public function remoteServer(CheckRemoteServerConnection $message): void
    {
        $server = $this->remoteServerManager->find($message->remoteServerId);
        if (null !== $server) {
            $this->connectionCheckService->checkRemoteServer($server);
        }
    }

    #[AsMessageHandler]
    public function backupDestination(CheckBackupDestinationConnection $message): void
    {
        $destination = $this->backupDestinationManager->find($message->backupDestinationId);
        if (null !== $destination) {
            $this->connectionCheckService->checkBackupDestination($destination);
        }
    }
}
