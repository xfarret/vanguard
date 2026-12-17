<?php

declare(strict_types=1);

namespace App\Entity;

use App\Audit\Auditable;
use App\Repository\NotificationStreamRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NotificationStreamRepository::class)]
#[ORM\Table(name: 'notification_streams')]
#[ORM\HasLifecycleCallbacks]
class NotificationStream implements Auditable
{
    public const string TYPE_EMAIL = 'email';
    public const string TYPE_DISCORD = 'discord_webhook';
    public const string TYPE_SLACK = 'slack_webhook';
    public const string TYPE_TEAMS = 'teams_webhook';
    public const string TYPE_PUSHOVER = 'pushover';
    public const string TYPE_TELEGRAM = 'telegram';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
    private string $label;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 255)]
    private string $type;

    #[ORM\Column(name: 'value', type: Types::STRING, length: 255, nullable: true, options: ['comment' => 'The type of notification stream, if its email it will be the email address etc.'])]
    private ?string $value = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'receive_successful_backup_notifications', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $receiveSuccessfulBackupNotifications = null;

    #[ORM\Column(name: 'receive_failed_backup_notifications', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $receiveFailedBackupNotifications = null;

    #[ORM\Column(name: 'additional_field_one', type: Types::TEXT, nullable: true)]
    private ?string $additionalFieldOne = null;

    #[ORM\Column(name: 'additional_field_two', type: Types::TEXT, nullable: true)]
    private ?string $additionalFieldTwo = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function setValue(?string $value): static
    {
        $this->value = $value;

        return $this;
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

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getReceiveSuccessfulBackupNotifications(): ?\DateTimeImmutable
    {
        return $this->receiveSuccessfulBackupNotifications;
    }

    public function setReceiveSuccessfulBackupNotifications(?\DateTimeImmutable $receiveSuccessfulBackupNotifications): static
    {
        $this->receiveSuccessfulBackupNotifications = $receiveSuccessfulBackupNotifications;

        return $this;
    }

    public function getReceiveFailedBackupNotifications(): ?\DateTimeImmutable
    {
        return $this->receiveFailedBackupNotifications;
    }

    public function setReceiveFailedBackupNotifications(?\DateTimeImmutable $receiveFailedBackupNotifications): static
    {
        $this->receiveFailedBackupNotifications = $receiveFailedBackupNotifications;

        return $this;
    }

    public function getAdditionalFieldOne(): ?string
    {
        return $this->additionalFieldOne;
    }

    public function setAdditionalFieldOne(?string $additionalFieldOne): static
    {
        $this->additionalFieldOne = $additionalFieldOne;

        return $this;
    }

    public function getAdditionalFieldTwo(): ?string
    {
        return $this->additionalFieldTwo;
    }

    public function setAdditionalFieldTwo(?string $additionalFieldTwo): static
    {
        $this->additionalFieldTwo = $additionalFieldTwo;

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

    public function hasSuccessfulBackupNotificationsEnabled(): bool
    {
        return $this->receiveSuccessfulBackupNotifications instanceof \DateTimeImmutable;
    }

    public function hasFailedBackupNotificationsEnabled(): bool
    {
        return $this->receiveFailedBackupNotifications instanceof \DateTimeImmutable;
    }

    /**
     * Les deux colonnes sont des dates dans le schéma Laravel, utilisées comme booléens :
     * la date d'activation, ou null.
     */
    public function setNotificationPreferences(bool $onSuccess, bool $onFailure): static
    {
        $now = new \DateTimeImmutable();
        $this->receiveSuccessfulBackupNotifications = $onSuccess ? ($this->receiveSuccessfulBackupNotifications ?? $now) : null;
        $this->receiveFailedBackupNotifications = $onFailure ? ($this->receiveFailedBackupNotifications ?? $now) : null;

        return $this;
    }

    public static function getAuditClass(): string
    {
        return 'App\\Models\\NotificationStream';
    }

    public static function getExcludedFromAuditing(): array
    {
        return [];
    }
}
