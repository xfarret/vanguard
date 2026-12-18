<?php

declare(strict_types=1);

namespace App\Entity;

use App\Audit\Auditable;
use App\Doctrine\Type\InetType;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'users_email_unique', columns: ['email'])]
#[ORM\HasLifecycleCallbacks]
class User implements Auditable, UserInterface, PasswordAuthenticatedUserInterface
{
    /** Valeur des colonnes polymorphes Laravel (tokenable_type, authenticatable_type…). */
    public const string MORPH_CLASS = 'App\\Models\\User';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 255)]
    private string $name;

    #[ORM\Column(name: 'email', type: Types::STRING, length: 255)]
    private string $email;

    #[ORM\Column(name: 'email_verified_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(name: 'password', type: Types::STRING, length: 255, nullable: true)]
    private ?string $password = null;

    #[ORM\Column(name: 'remember_token', type: Types::STRING, length: 100, nullable: true)]
    private ?string $rememberToken = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'timezone', type: Types::STRING, length: 255, options: ['default' => 'UTC'])]
    private string $timezone = 'UTC';

    #[ORM\ManyToOne(targetEntity: BackupDestination::class)]
    #[ORM\JoinColumn(name: 'preferred_backup_destination_id', nullable: true, onDelete: 'SET NULL')]
    private ?BackupDestination $preferredBackupDestination = null;

    #[ORM\Column(name: 'language', type: Types::STRING, length: 255, options: ['default' => 'en'])]
    private string $language = 'en';

    /**
     * Colonne propre à Symfony : Laravel l'ignore. Les mails suivent la langue même si
     * l'interface reste en anglais.
     */
    #[ORM\Column(name: 'language_for_interface', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $languageForInterface = true;

    #[ORM\Column(name: 'gravatar_email', type: Types::STRING, length: 255, nullable: true)]
    private ?string $gravatarEmail = null;

    #[ORM\Column(name: 'weekly_summary_opt_in_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $weeklySummaryOptInAt = null;

    #[ORM\Column(name: 'pagination_count', type: Types::INTEGER, options: ['default' => 15])]
    private int $paginationCount = 15;

    #[ORM\Column(name: 'last_two_factor_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastTwoFactorAt = null;

    #[ORM\Column(name: 'last_two_factor_ip', type: Types::STRING, length: 45, nullable: true)]
    private ?string $lastTwoFactorIp = null;

    #[ORM\Column(name: 'two_factor_verified_token', type: Types::STRING, length: 100, nullable: true)]
    private ?string $twoFactorVerifiedToken = null;

    #[ORM\Column(name: 'quiet_until', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $quietUntil = null;

    #[ORM\Column(name: 'registration_ip', type: InetType::NAME, nullable: true)]
    private ?string $registrationIp = null;

    #[ORM\Column(name: 'most_recent_login_ip', type: InetType::NAME, nullable: true)]
    private ?string $mostRecentLoginIp = null;

    #[ORM\Column(name: 'last_login_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function setEmailVerifiedAt(?\DateTimeImmutable $emailVerifiedAt): static
    {
        $this->emailVerifiedAt = $emailVerifiedAt;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getRememberToken(): ?string
    {
        return $this->rememberToken;
    }

    public function setRememberToken(?string $rememberToken): static
    {
        $this->rememberToken = $rememberToken;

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

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getPreferredBackupDestination(): ?BackupDestination
    {
        return $this->preferredBackupDestination;
    }

    public function setPreferredBackupDestination(?BackupDestination $preferredBackupDestination): static
    {
        $this->preferredBackupDestination = $preferredBackupDestination;

        return $this;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function setLanguage(string $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function usesLanguageForInterface(): bool
    {
        return $this->languageForInterface;
    }

    public function setLanguageForInterface(bool $languageForInterface): static
    {
        $this->languageForInterface = $languageForInterface;

        return $this;
    }

    /**
     * Langue des pages et des dates affichées : l'anglais si l'utilisateur garde
     * l'interface en anglais.
     */
    public function getInterfaceLanguage(): string
    {
        return $this->languageForInterface ? $this->language : 'en';
    }

    public function getGravatarEmail(): ?string
    {
        return $this->gravatarEmail;
    }

    public function setGravatarEmail(?string $gravatarEmail): static
    {
        $this->gravatarEmail = $gravatarEmail;

        return $this;
    }

    public function getWeeklySummaryOptInAt(): ?\DateTimeImmutable
    {
        return $this->weeklySummaryOptInAt;
    }

    public function setWeeklySummaryOptInAt(?\DateTimeImmutable $weeklySummaryOptInAt): static
    {
        $this->weeklySummaryOptInAt = $weeklySummaryOptInAt;

        return $this;
    }

    public function getPaginationCount(): int
    {
        return $this->paginationCount;
    }

    public function setPaginationCount(int $paginationCount): static
    {
        $this->paginationCount = $paginationCount;

        return $this;
    }

    public function getLastTwoFactorAt(): ?\DateTimeImmutable
    {
        return $this->lastTwoFactorAt;
    }

    public function setLastTwoFactorAt(?\DateTimeImmutable $lastTwoFactorAt): static
    {
        $this->lastTwoFactorAt = $lastTwoFactorAt;

        return $this;
    }

    public function getLastTwoFactorIp(): ?string
    {
        return $this->lastTwoFactorIp;
    }

    public function setLastTwoFactorIp(?string $lastTwoFactorIp): static
    {
        $this->lastTwoFactorIp = $lastTwoFactorIp;

        return $this;
    }

    public function getTwoFactorVerifiedToken(): ?string
    {
        return $this->twoFactorVerifiedToken;
    }

    public function setTwoFactorVerifiedToken(?string $twoFactorVerifiedToken): static
    {
        $this->twoFactorVerifiedToken = $twoFactorVerifiedToken;

        return $this;
    }

    public function getQuietUntil(): ?\DateTimeImmutable
    {
        return $this->quietUntil;
    }

    public function setQuietUntil(?\DateTimeImmutable $quietUntil): static
    {
        $this->quietUntil = $quietUntil;

        return $this;
    }

    public function getRegistrationIp(): ?string
    {
        return $this->registrationIp;
    }

    public function setRegistrationIp(?string $registrationIp): static
    {
        $this->registrationIp = $registrationIp;

        return $this;
    }

    public function getMostRecentLoginIp(): ?string
    {
        return $this->mostRecentLoginIp;
    }

    public function setMostRecentLoginIp(?string $mostRecentLoginIp): static
    {
        $this->mostRecentLoginIp = $mostRecentLoginIp;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?\DateTimeImmutable $lastLoginAt): static
    {
        $this->lastLoginAt = $lastLoginAt;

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

    /**
     * Le rôle administrateur dépend de ADMIN_EMAIL_ADDRESSES : App\Security\AdminVoter l'accorde.
     */
    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('A user without an email address cannot be authenticated.');
        }

        return $this->email;
    }

    public function getFirstName(): string
    {
        return explode(' ', $this->name)[0];
    }

    public function getLastName(): string
    {
        $parts = explode(' ', $this->name);

        return \count($parts) > 1 ? end($parts) : '';
    }

    /**
     * Avatar Gravatar de l'adresse choisie pour Gravatar, ou de l'adresse du compte.
     */
    public function gravatar(int $size = 80): string
    {
        return \sprintf('https://www.gravatar.com/avatar/%s?s=%d', md5(strtolower(trim($this->gravatarEmail ?? $this->email))), $size > 0 ? $size : 80);
    }

    public function hasQuietMode(): bool
    {
        return $this->quietUntil instanceof \DateTimeImmutable;
    }

    public function isOptedInForWeeklySummary(): bool
    {
        return $this->weeklySummaryOptInAt instanceof \DateTimeImmutable;
    }

    public static function getAuditClass(): string
    {
        return 'App\\Models\\User';
    }

    public static function getExcludedFromAuditing(): array
    {
        return [
            'quiet_until',
            'last_two_factor_at',
            'last_two_factor_ip',
        ];
    }
}
