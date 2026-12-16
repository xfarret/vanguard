<?php

declare(strict_types=1);

namespace App\BackupEngine\Model;

/**
 * Destination des sauvegardes : S3 (AWS, compatible S3, DigitalOcean Spaces), SFTP ou
 * « local » (un dossier du serveur sauvegardé lui-même).
 */
final readonly class DestinationSettings
{
    public const string TYPE_S3 = 's3';
    public const string TYPE_CUSTOM_S3 = 'custom_s3';
    public const string TYPE_DO_SPACES = 'digitalocean_spaces';
    public const string TYPE_LOCAL = 'local';
    public const string TYPE_SFTP = 'sftp';

    public function __construct(
        public string $type,
        public string $label,
        public ?string $s3AccessKey = null,
        #[\SensitiveParameter]
        public ?string $s3SecretKey = null,
        public ?string $s3BucketName = null,
        public ?string $s3Region = null,
        public ?string $s3Endpoint = null,
        public bool $s3PathStyleEndpoint = false,
        public ?string $sftpHost = null,
        public ?int $sftpPort = null,
        public ?string $sftpUsername = null,
        public ?string $sftpPath = null,
    ) {
    }

    public function isS3(): bool
    {
        return \in_array($this->type, [self::TYPE_S3, self::TYPE_CUSTOM_S3, self::TYPE_DO_SPACES], true);
    }

    /**
     * Libellé du type affiché dans le journal (BackupDestination::type() dans Laravel).
     */
    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_S3 => 'S3',
            self::TYPE_CUSTOM_S3 => 'Custom S3',
            self::TYPE_DO_SPACES => 'DigitalOcean Spaces',
            self::TYPE_LOCAL => 'Local',
            self::TYPE_SFTP => 'SFTP',
            default => $this->type,
        };
    }
}
