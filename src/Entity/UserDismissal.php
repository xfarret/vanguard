<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserDismissalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserDismissalRepository::class)]
#[ORM\Table(name: 'user_dismissals')]
#[ORM\UniqueConstraint(name: 'user_dismissals_user_id_dismissable_type_dismissable_id_unique', columns: ['user_id', 'dismissable_type', 'dismissable_id'])]
#[ORM\Index(name: 'user_dismissals_dismissable_type_dismissable_id_index', columns: ['dismissable_type', 'dismissable_id'])]
#[ORM\HasLifecycleCallbacks]
class UserDismissal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'dismissable_type', type: Types::STRING, length: 255)]
    private string $dismissableType;

    #[ORM\Column(name: 'dismissable_id', type: Types::STRING, length: 255)]
    private string $dismissableId;

    #[ORM\Column(name: 'dismissed_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dismissedAt;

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

    public function getDismissableType(): string
    {
        return $this->dismissableType;
    }

    public function setDismissableType(string $dismissableType): static
    {
        $this->dismissableType = $dismissableType;

        return $this;
    }

    public function getDismissableId(): string
    {
        return $this->dismissableId;
    }

    public function setDismissableId(string $dismissableId): static
    {
        $this->dismissableId = $dismissableId;

        return $this;
    }

    public function getDismissedAt(): \DateTimeImmutable
    {
        return $this->dismissedAt;
    }

    public function setDismissedAt(\DateTimeImmutable $dismissedAt): static
    {
        $this->dismissedAt = $dismissedAt;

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
