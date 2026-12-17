<?php

declare(strict_types=1);

namespace App\Entity;

use App\Audit\Auditable;
use App\Doctrine\Type\EncryptedStringType;
use App\Repository\BackupDestinationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BackupDestinationRepository::class)]
#[ORM\Table(name: 'backup_destinations')]
#[ORM\HasLifecycleCallbacks]
class BackupDestination implements Auditable
{
    public const string TYPE_CUSTOM_S3 = 'custom_s3';
    public const string TYPE_S3 = 's3';
    public const string TYPE_LOCAL = 'local';
    public const string TYPE_SFTP = 'sftp';
    public const string TYPE_DO_SPACES = 'digitalocean_spaces';

    public const string STATUS_REACHABLE = 'reachable';
    public const string STATUS_UNREACHABLE = 'unreachable';
    public const string STATUS_UNKNOWN = 'unknown';
    public const string STATUS_CHECKING = 'checking';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
    private string $label;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 255)]
    private string $type;

    #[ORM\Column(name: 's3_access_key', type: EncryptedStringType::NAME, nullable: true)]
    private ?string $s3AccessKey = null;

    #[ORM\Column(name: 's3_secret_key', type: EncryptedStringType::NAME, nullable: true)]
    private ?string $s3SecretKey = null;

    #[ORM\Column(name: 's3_bucket_name', type: EncryptedStringType::NAME, nullable: true)]
    private ?string $s3BucketName = null;

    #[ORM\Column(name: 'custom_s3_region', type: Types::STRING, length: 255, nullable: true)]
    private ?string $customS3Region = null;

    #[ORM\Column(name: 'custom_s3_endpoint', type: EncryptedStringType::NAME, nullable: true)]
    private ?string $customS3Endpoint = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'path_style_endpoint', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $pathStyleEndpoint = false;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 255, options: ['default' => 'unknown'])]
    private string $status = 'unknown';

    #[ORM\Column(name: 'sftp_host', type: Types::STRING, length: 255, nullable: true)]
    private ?string $sftpHost = null;

    #[ORM\Column(name: 'sftp_port', type: Types::INTEGER, nullable: true)]
    private ?int $sftpPort = null;

    #[ORM\Column(name: 'sftp_username', type: Types::STRING, length: 255, nullable: true)]
    private ?string $sftpUsername = null;

    #[ORM\Column(name: 'sftp_path', type: Types::STRING, length: 255, nullable: true)]
    private ?string $sftpPath = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Nom du type affiché dans les notifications (BackupDestination::type() dans Laravel).
     */
    public function getTypeLabel(): ?string
    {
        return match ($this->type) {
            self::TYPE_S3 => 'S3',
            self::TYPE_CUSTOM_S3 => 'Custom S3',
            self::TYPE_LOCAL => 'Local',
            self::TYPE_DO_SPACES => 'DigitalOcean Spaces',
            self::TYPE_SFTP => 'SFTP',
            default => null,
        };
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getS3AccessKey(): ?string
    {
        return $this->s3AccessKey;
    }

    public function setS3AccessKey(?string $s3AccessKey): static
    {
        $this->s3AccessKey = $s3AccessKey;

        return $this;
    }

    public function getS3SecretKey(): ?string
    {
        return $this->s3SecretKey;
    }

    public function setS3SecretKey(?string $s3SecretKey): static
    {
        $this->s3SecretKey = $s3SecretKey;

        return $this;
    }

    public function getS3BucketName(): ?string
    {
        return $this->s3BucketName;
    }

    public function setS3BucketName(?string $s3BucketName): static
    {
        $this->s3BucketName = $s3BucketName;

        return $this;
    }

    public function getCustomS3Region(): ?string
    {
        return $this->customS3Region;
    }

    public function setCustomS3Region(?string $customS3Region): static
    {
        $this->customS3Region = $customS3Region;

        return $this;
    }

    public function getCustomS3Endpoint(): ?string
    {
        return $this->customS3Endpoint;
    }

    public function setCustomS3Endpoint(?string $customS3Endpoint): static
    {
        $this->customS3Endpoint = $customS3Endpoint;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isPathStyleEndpoint(): bool
    {
        return $this->pathStyleEndpoint;
    }

    public function setPathStyleEndpoint(bool $pathStyleEndpoint): static
    {
        $this->pathStyleEndpoint = $pathStyleEndpoint;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSftpHost(): ?string
    {
        return $this->sftpHost;
    }

    public function setSftpHost(?string $sftpHost): static
    {
        $this->sftpHost = $sftpHost;

        return $this;
    }

    public function getSftpPort(): ?int
    {
        return $this->sftpPort;
    }

    public function setSftpPort(?int $sftpPort): static
    {
        $this->sftpPort = $sftpPort;

        return $this;
    }

    public function getSftpUsername(): ?string
    {
        return $this->sftpUsername;
    }

    public function setSftpUsername(?string $sftpUsername): static
    {
        $this->sftpUsername = $sftpUsername;

        return $this;
    }

    public function getSftpPath(): ?string
    {
        return $this->sftpPath;
    }

    public function setSftpPath(?string $sftpPath): static
    {
        $this->sftpPath = $sftpPath;

        return $this;
    }

    #[ORM\PrePersist]
    public function initializeTimestamps(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt ??= $now;
        $this->updatedAt ??= $now;
    }

    #[ORM\PreUpdate]
    public function refreshUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public static function getAuditClass(): string
    {
        return 'App\\Models\\BackupDestination';
    }

    public static function getExcludedFromAuditing(): array
    {
        return [
            'status',
        ];
    }
}
