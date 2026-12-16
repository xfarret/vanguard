<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BackupTaskDataRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BackupTaskDataRepository::class)]
#[ORM\Table(name: 'backup_task_data')]
#[ORM\HasLifecycleCallbacks]
class BackupTaskData
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BackupTask::class)]
    #[ORM\JoinColumn(name: 'backup_task_id', nullable: false, onDelete: 'CASCADE')]
    private BackupTask $backupTask;

    #[ORM\Column(name: 'size', type: Types::BIGINT, nullable: true, options: ['comment' => 'The size of the backup data in bytes, whether it is DB or files etc.'])]
    private ?int $size = null;

    #[ORM\Column(name: 'duration', type: Types::STRING, length: 255)]
    private string $duration;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBackupTask(): BackupTask
    {
        return $this->backupTask;
    }

    public function setBackupTask(BackupTask $backupTask): static
    {
        $this->backupTask = $backupTask;

        return $this;
    }

    public function getSize(): ?int
    {
        return $this->size;
    }

    public function setSize(?int $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getDuration(): string
    {
        return $this->duration;
    }

    public function setDuration(string $duration): static
    {
        $this->duration = $duration;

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
