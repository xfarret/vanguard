<?php

declare(strict_types=1);

namespace App\BackupEngine;

use App\BackupEngine\Destination\DefaultDestinationFactory;
use App\BackupEngine\Destination\SftpDestination;
use App\BackupEngine\Exception\DestinationException;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ServerSettings;
use App\BackupEngine\Ssh\SshConnector;
use Psr\Log\LoggerInterface;

/**
 * Vérifie qu'un serveur ou une destination est joignable, comme les actions
 * CheckRemoteServerConnection, CheckS3Connection et CheckSftpConnection de Laravel.
 * Une vérification qui échoue lève une exception qui en donne la raison.
 */
final readonly class ConnectionChecker
{
    private const int CONNECTION_TIMEOUT = 30;

    public function __construct(
        private SshConnector $sshConnector,
        private DefaultDestinationFactory $destinationFactory,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws Exception\SshConnectionException
     */
    public function checkServer(ServerSettings $server): void
    {
        $this->sshConnector->connect($server->host, $server->port, $server->username, self::CONNECTION_TIMEOUT);
    }

    /**
     * S3 : la liste des buckets. SFTP : écriture puis suppression d'un fichier dans le
     * dossier de la destination.
     *
     * @throws Exception\BackupException
     */
    public function checkDestination(DestinationSettings $settings): void
    {
        if ($settings->isS3()) {
            try {
                $this->destinationFactory->s3Client($settings)->listBuckets()->resolve();
            } catch (\Throwable $throwable) {
                $this->logger->error('[S3] Failed to list buckets: '.$throwable->getMessage());

                throw new DestinationException('Failed to list buckets: '.$throwable->getMessage(), 0, $throwable);
            }

            return;
        }
        if (DestinationSettings::TYPE_SFTP !== $settings->type) {
            throw new DestinationException('Backup destination is not an S3 or SFTP connection.');
        }

        $sftp = $this->sshConnector->connect((string) $settings->sftpHost, $settings->sftpPort ?? 22, (string) $settings->sftpUsername, self::CONNECTION_TIMEOUT);
        $destination = new SftpDestination($sftp, (string) $settings->sftpPath, null, $this->logger);
        $basePath = \dirname($destination->fullPath('placeholder'));
        $probePath = $destination->fullPath('.vanguard-connection-check-'.bin2hex(random_bytes(4)));
        $stat = $sftp->stat($basePath);
        $writable = ((\is_array($stat) && 2 === ($stat['type'] ?? null)) || $sftp->mkdir($basePath, 0755, true))
            && $sftp->put($probePath, 'vanguard')
            && $sftp->delete($probePath, false);
        if (!$writable) {
            $this->logger->error('[SFTP] Destination directory is not writable.', ['path' => $basePath, 'error' => $sftp->getLastError()]);

            throw new DestinationException(\sprintf('The destination directory %s is not writable: %s', $basePath, $sftp->getLastError()));
        }
    }
}
