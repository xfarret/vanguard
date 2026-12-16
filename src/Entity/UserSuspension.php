<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserSuspensionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserSuspensionRepository::class)]
#[ORM\Table(name: 'user_suspensions')]
#[ORM\HasLifecycleCallbacks]
class UserSuspension
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'admin_user_id', nullable: true, onDelete: 'CASCADE')]
    private ?User $admin = null;

    #[ORM\Column(name: 'suspended_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $suspendedAt = null;

    #[ORM\Column(name: 'suspended_until', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $suspendedUntil = null;

    #[ORM\Column(name: 'lifted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $liftedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'lifted_by_admin_user_id', nullable: true, onDelete: 'CASCADE')]
    private ?User $liftedByAdmin = null;

    #[ORM\Column(name: 'suspended_reason', type: Types::STRING, length: 255, nullable: true)]
    private ?string $suspendedReason = null;

    #[ORM\Column(name: 'private_note', type: Types::TEXT, nullable: true)]
    private ?string $privateNote = null;

    #[ORM\Column(name: 'unsuspension_note', type: Types::TEXT, nullable: true)]
    private ?string $unsuspensionNote = null;

    #[ORM\Column(name: 'notify_user_upon_suspension_being_lifted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $notifyUserUponSuspensionBeingLiftedAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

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

    public function getAdmin(): ?User
    {
        return $this->admin;
    }

    public function setAdmin(?User $admin): static
    {
        $this->admin = $admin;

        return $this;
    }

    public function getSuspendedAt(): ?\DateTimeImmutable
    {
        return $this->suspendedAt;
    }

    public function setSuspendedAt(?\DateTimeImmutable $suspendedAt): static
    {
        $this->suspendedAt = $suspendedAt;

        return $this;
    }

    public function getSuspendedUntil(): ?\DateTimeImmutable
    {
        return $this->suspendedUntil;
    }

    public function setSuspendedUntil(?\DateTimeImmutable $suspendedUntil): static
    {
        $this->suspendedUntil = $suspendedUntil;

        return $this;
    }

    public function getLiftedAt(): ?\DateTimeImmutable
    {
        return $this->liftedAt;
    }

    public function setLiftedAt(?\DateTimeImmutable $liftedAt): static
    {
        $this->liftedAt = $liftedAt;

        return $this;
    }

    public function getLiftedByAdmin(): ?User
    {
        return $this->liftedByAdmin;
    }

    public function setLiftedByAdmin(?User $liftedByAdmin): static
    {
        $this->liftedByAdmin = $liftedByAdmin;

        return $this;
    }

    public function getSuspendedReason(): ?string
    {
        return $this->suspendedReason;
    }

    public function setSuspendedReason(?string $suspendedReason): static
    {
        $this->suspendedReason = $suspendedReason;

        return $this;
    }

    public function getPrivateNote(): ?string
    {
        return $this->privateNote;
    }

    public function setPrivateNote(?string $privateNote): static
    {
        $this->privateNote = $privateNote;

        return $this;
    }

    public function getUnsuspensionNote(): ?string
    {
        return $this->unsuspensionNote;
    }

    public function setUnsuspensionNote(?string $unsuspensionNote): static
    {
        $this->unsuspensionNote = $unsuspensionNote;

        return $this;
    }

    public function getNotifyUserUponSuspensionBeingLiftedAt(): ?\DateTimeImmutable
    {
        return $this->notifyUserUponSuspensionBeingLiftedAt;
    }

    public function setNotifyUserUponSuspensionBeingLiftedAt(?\DateTimeImmutable $notifyUserUponSuspensionBeingLiftedAt): static
    {
        $this->notifyUserUponSuspensionBeingLiftedAt = $notifyUserUponSuspensionBeingLiftedAt;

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
