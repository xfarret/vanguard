<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BackupTaskLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BackupTaskLogRepository::class)]
#[ORM\Table(name: 'backup_task_logs')]
#[ORM\HasLifecycleCallbacks]
class BackupTaskLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BackupTask::class)]
    #[ORM\JoinColumn(name: 'backup_task_id', nullable: false, onDelete: 'CASCADE')]
    private BackupTask $backupTask;

    #[ORM\Column(name: 'output', type: Types::TEXT)]
    private string $output;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'finished_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(name: 'successful_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $successfulAt = null;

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

    public function getOutput(): string
    {
        return $this->output;
    }

    public function setOutput(string $output): static
    {
        $this->output = $output;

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

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?\DateTimeImmutable $finishedAt): static
    {
        $this->finishedAt = $finishedAt;

        return $this;
    }

    public function getSuccessfulAt(): ?\DateTimeImmutable
    {
        return $this->successfulAt;
    }

    public function setSuccessfulAt(?\DateTimeImmutable $successfulAt): static
    {
        $this->successfulAt = $successfulAt;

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
