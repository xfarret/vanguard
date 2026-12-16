<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\Type\EncryptedStringType;
use App\Repository\TwoFactorAuthenticationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TwoFactorAuthenticationRepository::class)]
#[ORM\Table(name: 'two_factor_authentications')]
#[ORM\UniqueConstraint(name: 'two_factor_authenticatable_unique', columns: ['authenticatable_type', 'authenticatable_id'])]
#[ORM\Index(name: 'two_factor_authenticatable_index', columns: ['authenticatable_type', 'authenticatable_id'])]
#[ORM\HasLifecycleCallbacks]
class TwoFactorAuthentication
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'authenticatable_type', type: Types::STRING, length: 255)]
    private string $authenticatableType;

    #[ORM\Column(name: 'authenticatable_id', type: Types::BIGINT)]
    private int $authenticatableId;

    #[ORM\Column(name: 'shared_secret', type: EncryptedStringType::NAME)]
    private string $sharedSecret;

    #[ORM\Column(name: 'enabled_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $enabledAt = null;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
    private string $label;

    #[ORM\Column(name: 'digits', type: Types::SMALLINT, options: ['default' => 6])]
    private int $digits = 6;

    #[ORM\Column(name: 'seconds', type: Types::SMALLINT, options: ['default' => 30])]
    private int $seconds = 30;

    #[ORM\Column(name: '"window"', type: Types::SMALLINT, options: ['default' => 0])]
    private int $window = 0;

    #[ORM\Column(name: 'algorithm', type: Types::STRING, length: 16, options: ['default' => 'sha1'])]
    private string $algorithm = 'sha1';

    #[ORM\Column(name: 'recovery_codes', type: EncryptedStringType::NAME, nullable: true)]
    private ?string $recoveryCodes = null;

    #[ORM\Column(name: 'recovery_codes_generated_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $recoveryCodesGeneratedAt = null;

    /** @var array<mixed>|null */
    #[ORM\Column(name: 'safe_devices', type: Types::JSON, nullable: true)]
    private ?array $safeDevices = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthenticatableType(): string
    {
        return $this->authenticatableType;
    }

    public function setAuthenticatableType(string $authenticatableType): static
    {
        $this->authenticatableType = $authenticatableType;

        return $this;
    }

    public function getAuthenticatableId(): int
    {
        return $this->authenticatableId;
    }

    public function setAuthenticatableId(int $authenticatableId): static
    {
        $this->authenticatableId = $authenticatableId;

        return $this;
    }

    public function getSharedSecret(): string
    {
        return $this->sharedSecret;
    }

    public function setSharedSecret(string $sharedSecret): static
    {
        $this->sharedSecret = $sharedSecret;

        return $this;
    }

    public function getEnabledAt(): ?\DateTimeImmutable
    {
        return $this->enabledAt;
    }

    public function setEnabledAt(?\DateTimeImmutable $enabledAt): static
    {
        $this->enabledAt = $enabledAt;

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

    public function getDigits(): int
    {
        return $this->digits;
    }

    public function setDigits(int $digits): static
    {
        $this->digits = $digits;

        return $this;
    }

    public function getSeconds(): int
    {
        return $this->seconds;
    }

    public function setSeconds(int $seconds): static
    {
        $this->seconds = $seconds;

        return $this;
    }

    public function getWindow(): int
    {
        return $this->window;
    }

    public function setWindow(int $window): static
    {
        $this->window = $window;

        return $this;
    }

    public function getAlgorithm(): string
    {
        return $this->algorithm;
    }

    public function setAlgorithm(string $algorithm): static
    {
        $this->algorithm = $algorithm;

        return $this;
    }

    public function getRecoveryCodes(): ?string
    {
        return $this->recoveryCodes;
    }

    public function setRecoveryCodes(?string $recoveryCodes): static
    {
        $this->recoveryCodes = $recoveryCodes;

        return $this;
    }

    public function getRecoveryCodesGeneratedAt(): ?\DateTimeImmutable
    {
        return $this->recoveryCodesGeneratedAt;
    }

    public function setRecoveryCodesGeneratedAt(?\DateTimeImmutable $recoveryCodesGeneratedAt): static
    {
        $this->recoveryCodesGeneratedAt = $recoveryCodesGeneratedAt;

        return $this;
    }

    /** @return array<mixed>|null */
    public function getSafeDevices(): ?array
    {
        return $this->safeDevices;
    }

    /** @param array<mixed>|null $safeDevices */
    public function setSafeDevices(?array $safeDevices): static
    {
        $this->safeDevices = $safeDevices;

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
