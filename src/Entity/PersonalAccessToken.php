<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PersonalAccessTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PersonalAccessTokenRepository::class)]
#[ORM\Table(name: 'personal_access_tokens')]
#[ORM\UniqueConstraint(name: 'personal_access_tokens_token_unique', columns: ['token'])]
#[ORM\Index(name: 'personal_access_tokens_tokenable_type_tokenable_id_index', columns: ['tokenable_type', 'tokenable_id'])]
#[ORM\HasLifecycleCallbacks]
class PersonalAccessToken
{
    public const int NOTIFICATION_START_DAYS = 3;
    public const int NOTIFICATION_INTERVAL_DAYS = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'tokenable_type', type: Types::STRING, length: 255)]
    private string $tokenableType;

    #[ORM\Column(name: 'tokenable_id', type: Types::BIGINT)]
    private int $tokenableId;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 255)]
    private string $name;

    #[ORM\Column(name: 'token', type: Types::STRING, length: 64)]
    private string $token;

    #[ORM\Column(name: 'abilities', type: Types::TEXT, nullable: true)]
    private ?string $abilities = null;

    #[ORM\Column(name: 'last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'mobile_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $mobileAt = null;

    #[ORM\Column(name: 'last_notification_sent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastNotificationSentAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTokenableType(): string
    {
        return $this->tokenableType;
    }

    public function setTokenableType(string $tokenableType): static
    {
        $this->tokenableType = $tokenableType;

        return $this;
    }

    public function getTokenableId(): int
    {
        return $this->tokenableId;
    }

    public function setTokenableId(int $tokenableId): static
    {
        $this->tokenableId = $tokenableId;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function setToken(string $token): static
    {
        $this->token = $token;

        return $this;
    }

    public function getAbilities(): ?string
    {
        return $this->abilities;
    }

    public function setAbilities(?string $abilities): static
    {
        $this->abilities = $abilities;

        return $this;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function setLastUsedAt(?\DateTimeImmutable $lastUsedAt): static
    {
        $this->lastUsedAt = $lastUsedAt;

        return $this;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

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

    public function getMobileAt(): ?\DateTimeImmutable
    {
        return $this->mobileAt;
    }

    public function setMobileAt(?\DateTimeImmutable $mobileAt): static
    {
        $this->mobileAt = $mobileAt;

        return $this;
    }

    public function getLastNotificationSentAt(): ?\DateTimeImmutable
    {
        return $this->lastNotificationSentAt;
    }

    public function setLastNotificationSentAt(?\DateTimeImmutable $lastNotificationSentAt): static
    {
        $this->lastNotificationSentAt = $lastNotificationSentAt;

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
}
