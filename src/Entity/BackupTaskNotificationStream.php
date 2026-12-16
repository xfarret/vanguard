<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BackupTaskNotificationStreamRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BackupTaskNotificationStreamRepository::class)]
#[ORM\Table(name: 'backup_task_notification_streams')]
#[ORM\HasLifecycleCallbacks]
class BackupTaskNotificationStream
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: BackupTask::class, inversedBy: 'notificationStreamLinks')]
    #[ORM\JoinColumn(name: 'backup_task_id', nullable: false, onDelete: 'CASCADE')]
    private BackupTask $backupTask;

    #[ORM\ManyToOne(targetEntity: NotificationStream::class)]
    #[ORM\JoinColumn(name: 'notification_stream_id', nullable: false, onDelete: 'CASCADE')]
    private NotificationStream $notificationStream;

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

    public function getNotificationStream(): NotificationStream
    {
        return $this->notificationStream;
    }

    public function setNotificationStream(NotificationStream $notificationStream): static
    {
        $this->notificationStream = $notificationStream;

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
