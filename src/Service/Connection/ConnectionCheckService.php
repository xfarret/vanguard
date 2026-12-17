<?php

declare(strict_types=1);

namespace App\Service\Connection;

use App\Service\Backup\BackupRequestFactory;
use App\Service\Mercure\LiveUpdateService;
use App\Manager\BackupDestinationManager;
use App\Manager\RemoteServerManager;
use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Model\ServerSettings;
use App\Entity\BackupDestination;
use App\Entity\RemoteServer;
use Psr\Log\LoggerInterface;

/**
 * Contrôle d'un serveur ou d'une destination : enregistre le résultat dans son statut et le
 * diffuse sur Mercure, comme les actions Check*Connection de Laravel.
 */
final readonly class ConnectionCheckService
{
    public function __construct(
        private ConnectionChecker $checker,
        private BackupRequestFactory $backupRequestFactory,
        private RemoteServerManager $remoteServerManager,
        private BackupDestinationManager $backupDestinationManager,
        private LiveUpdateService $liveUpdateService,
        private LoggerInterface $logger,
    ) {
    }

    public function checkRemoteServer(RemoteServer $server): bool
    {
        try {
            $this->checker->checkServer(new ServerSettings($server->getIpAddress(), (int) $server->getPort(), $server->getUsername()));
            $online = true;
        } catch (BackupException $exception) {
            $this->logger->info('[Server Connection Check] Unable to connect to remote server (offline)', ['error' => $exception->getMessage(), 'server_id' => $server->getId()]);
            $online = false;
        }

        $server->setConnectivityStatus($online ? RemoteServer::STATUS_ONLINE : RemoteServer::STATUS_OFFLINE);
        $this->remoteServerManager->flush();
        $this->liveUpdateService->remoteServerStatusChanged($server);

        return $online;
    }

    public static function supportsBackupDestination(BackupDestination $destination): bool
    {
        return \in_array($destination->getType(), [BackupDestination::TYPE_S3, BackupDestination::TYPE_CUSTOM_S3, BackupDestination::TYPE_DO_SPACES, BackupDestination::TYPE_SFTP], true);
    }

    /**
     * Une destination locale n'est pas contrôlée : false, statut inchangé.
     */
    public function checkBackupDestination(BackupDestination $destination): bool
    {
        if (!self::supportsBackupDestination($destination)) {
            return false;
        }

        try {
            $this->checker->checkDestination($this->backupRequestFactory->destinationSettings($destination));
            $reachable = true;
        } catch (BackupException $exception) {
            $this->logger->error('Connection check of backup destination {id} failed: {error}', ['id' => $destination->getId(), 'error' => $exception->getMessage()]);
            $reachable = false;
        }

        $destination->setStatus($reachable ? BackupDestination::STATUS_REACHABLE : BackupDestination::STATUS_UNREACHABLE);
        $this->backupDestinationManager->flush();
        $this->liveUpdateService->backupDestinationStatusChanged($destination);

        return $reachable;
    }
}
