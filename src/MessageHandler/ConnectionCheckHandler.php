<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Connection\ConnectionChecks;
use App\Message\CheckBackupDestinationConnection;
use App\Message\CheckRemoteServerConnection;
use App\Repository\BackupDestinationRepository;
use App\Repository\RemoteServerRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Remplace CheckRemoteServerConnectionJob, CheckBackupDestinationsS3ConnectionJob et
 * CheckBackupDestinationSftpConnectionJob.
 */
final readonly class ConnectionCheckHandler
{
    public function __construct(
        private ConnectionChecks $checks,
        private RemoteServerRepository $servers,
        private BackupDestinationRepository $destinations,
    ) {
    }

    #[AsMessageHandler]
    public function remoteServer(CheckRemoteServerConnection $message): void
    {
        $server = $this->servers->find($message->remoteServerId);
        if (null !== $server) {
            $this->checks->checkRemoteServer($server);
        }
    }

    #[AsMessageHandler]
    public function backupDestination(CheckBackupDestinationConnection $message): void
    {
        $destination = $this->destinations->find($message->backupDestinationId);
        if (null !== $destination) {
            $this->checks->checkBackupDestination($destination);
        }
    }
}
