<?php

declare(strict_types=1);

namespace App\Entity;

use App\Audit\Auditable;
use App\Doctrine\Type\EncryptedStringType;
use App\Repository\RemoteServerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RemoteServerRepository::class)]
#[ORM\Table(name: 'remote_servers')]
#[ORM\HasLifecycleCallbacks]
class RemoteServer implements Auditable
{
    public const string STATUS_ONLINE = 'online';
    public const string STATUS_OFFLINE = 'offline';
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

    #[ORM\Column(name: 'ip_address', type: Types::STRING, length: 255)]
    private string $ipAddress;

    #[ORM\Column(name: 'username', type: Types::STRING, length: 255)]
    private string $username;

    #[ORM\Column(name: 'port', type: Types::STRING, length: 255, options: ['default' => '22'])]
    private string $port = '22';

    #[ORM\Column(name: 'last_connected_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastConnectedAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'connectivity_status', type: Types::STRING, length: 255, nullable: true)]
    private ?string $connectivityStatus = null;

    #[ORM\Column(name: 'database_password', type: EncryptedStringType::NAME, length: 255, nullable: true)]
    private ?string $databasePassword = null;

    #[ORM\Column(name: 'marked_for_deletion_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $markedForDeletionAt = null;

    #[ORM\Column(name: 'database_username', type: Types::STRING, length: 255, nullable: true)]
    private ?string $databaseUsername = null;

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

    public function getIpAddress(): string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getPort(): string
    {
        return $this->port;
    }

    public function setPort(string $port): static
    {
        $this->port = $port;

        return $this;
    }

    public function getLastConnectedAt(): ?\DateTimeImmutable
    {
        return $this->lastConnectedAt;
    }

    public function setLastConnectedAt(?\DateTimeImmutable $lastConnectedAt): static
    {
        $this->lastConnectedAt = $lastConnectedAt;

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

    public function getConnectivityStatus(): ?string
    {
        return $this->connectivityStatus;
    }

    public function setConnectivityStatus(?string $connectivityStatus): static
    {
        $this->connectivityStatus = $connectivityStatus;

        return $this;
    }

    public function getDatabasePassword(): ?string
    {
        return $this->databasePassword;
    }

    public function setDatabasePassword(?string $databasePassword): static
    {
        $this->databasePassword = $databasePassword;

        return $this;
    }

    public function getMarkedForDeletionAt(): ?\DateTimeImmutable
    {
        return $this->markedForDeletionAt;
    }

    public function setMarkedForDeletionAt(?\DateTimeImmutable $markedForDeletionAt): static
    {
        $this->markedForDeletionAt = $markedForDeletionAt;

        return $this;
    }

    /**
     * Sans espaces autour, ou null s'il est vide (getDatabaseUsername() de Laravel) :
     * l'API, contrairement à Laravel, ne retire pas les espaces des valeurs reçues.
     */
    public function getDatabaseUsername(): ?string
    {
        $databaseUsername = trim((string) $this->databaseUsername);

        return '' === $databaseUsername ? null : $databaseUsername;
    }

    public function setDatabaseUsername(?string $databaseUsername): static
    {
        $this->databaseUsername = $databaseUsername;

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
        return 'App\\Models\\RemoteServer';
    }

    public static function getExcludedFromAuditing(): array
    {
        return [
            'connectivity_status',
            'marked_for_deletion_at',
        ];
    }
}
