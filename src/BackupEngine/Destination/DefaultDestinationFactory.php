<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use App\BackupEngine\EngineSettings;
use App\BackupEngine\Exception\DestinationException;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use Aws\S3\S3Client;
use Psr\Log\LoggerInterface;

final readonly class DefaultDestinationFactory implements DestinationFactory
{
    public function __construct(
        private SshConnector $sshConnector,
        private LoggerInterface $logger,
        private EngineSettings $settings = new EngineSettings(),
    ) {
    }

    public function create(DestinationSettings $settings, SftpClient $server, ?string $storePath): Destination
    {
        return match (true) {
            $settings->isS3() => new S3Destination($this->s3Client($settings), (string) $settings->s3BucketName, $this->logger, $this->settings->retryDelaySeconds),
            DestinationSettings::TYPE_SFTP === $settings->type => new SftpDestination(
                $this->sshConnector->connect((string) $settings->sftpHost, $settings->sftpPort ?? 22, (string) $settings->sftpUsername, $this->settings->sshCommandTimeout),
                (string) $settings->sftpPath,
                $storePath,
                $this->logger,
                $this->settings->retryDelaySeconds,
            ),
            DestinationSettings::TYPE_LOCAL === $settings->type => null === $storePath
                ? throw new DestinationException('A store path is required for a local backup destination.')
                : new LocalDestination($server, $storePath, $this->logger, $this->settings->retryDelaySeconds),
            default => throw new DestinationException('Unsupported destination driver: '.$settings->type),
        };
    }

    /**
     * Même configuration que BackupDestination::getS3Client() dans Laravel.
     */
    public function s3Client(DestinationSettings $settings): S3Client
    {
        $config = [
            'version' => 'latest',
            'use_path_style_endpoint' => $settings->s3PathStyleEndpoint,
            'region' => $settings->s3Region ?? (DestinationSettings::TYPE_S3 === $settings->type ? '' : 'us-east-1'),
            'credentials' => ['key' => (string) $settings->s3AccessKey, 'secret' => (string) $settings->s3SecretKey],
        ];
        if (\in_array($settings->type, [DestinationSettings::TYPE_CUSTOM_S3, DestinationSettings::TYPE_DO_SPACES], true)) {
            $config['endpoint'] = $settings->s3Endpoint;
        }

        return new S3Client($config);
    }
}
