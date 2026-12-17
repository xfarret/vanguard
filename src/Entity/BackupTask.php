<?php

declare(strict_types=1);

namespace App\Entity;

use App\Audit\Auditable;
use App\Doctrine\Type\EncryptedStringType;
use App\Repository\BackupTaskRepository;
use App\Validator\UniqueRunTimePerServer;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\Clock;

#[ORM\Entity(repositoryClass: BackupTaskRepository::class)]
#[ORM\Table(name: 'backup_tasks')]
#[ORM\Index(name: 'backup_tasks_label_index', columns: ['label'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueRunTimePerServer]
class BackupTask implements Auditable
{
    public const string STATUS_READY = 'ready';
    public const string STATUS_RUNNING = 'running';
    public const string FREQUENCY_DAILY = 'daily';
    public const string FREQUENCY_WEEKLY = 'weekly';
    public const string TYPE_FILES = 'files';
    public const string TYPE_DATABASE = 'database';

    private const string TOKEN_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
    private string $label;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'source_path', type: Types::STRING, length: 255, nullable: true)]
    private ?string $sourcePath = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: BackupDestination::class)]
    #[ORM\JoinColumn(name: 'backup_destination_id', nullable: false, onDelete: 'CASCADE')]
    private BackupDestination $backupDestination;

    #[ORM\ManyToOne(targetEntity: RemoteServer::class)]
    #[ORM\JoinColumn(name: 'remote_server_id', nullable: true, onDelete: 'CASCADE')]
    private ?RemoteServer $remoteServer = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 255, options: ['default' => 'ready'])]
    private string $status = 'ready';

    #[ORM\Column(name: 'frequency', type: Types::STRING, length: 255, nullable: true)]
    private ?string $frequency = null;

    #[ORM\Column(name: 'custom_cron_expression', type: Types::STRING, length: 255, nullable: true, options: ['comment' => 'Cron expression for scheduling the backup task'])]
    private ?string $customCronExpression = null;

    #[ORM\Column(name: 'last_run_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastRunAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'time_to_run_at', type: Types::STRING, length: 255, nullable: true)]
    private ?string $timeToRunAt = null;

    #[ORM\Column(name: 'last_scheduled_weekly_run_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastScheduledWeeklyRunAt = null;

    /**
     * Jour des sauvegardes hebdomadaires, de 0 (dimanche) à 6, comme dans une expression cron.
     * Laravel ne stockait pas de jour : voir LaravelImport\Step\WeeklyDayStep.
     */
    #[ORM\Column(name: 'weekly_day', type: Types::SMALLINT, nullable: true, options: ['comment' => 'Day of the weekly backups, 0 (Sunday) to 6'])]
    private ?int $weeklyDay = null;

    #[ORM\Column(name: 'maximum_backups_to_keep', type: Types::INTEGER, options: ['default' => 5])]
    private int $maximumBackupsToKeep = 5;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 255, options: ['default' => 'files'])]
    private string $type = 'files';

    #[ORM\Column(name: 'database_name', type: Types::STRING, length: 255, nullable: true)]
    private ?string $databaseName = null;

    #[ORM\Column(name: 'paused_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $pausedAt = null;

    #[ORM\Column(name: 'appended_file_name', type: Types::STRING, length: 255, nullable: true)]
    private ?string $appendedFileName = null;

    #[ORM\Column(name: 'last_script_update_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastScriptUpdateAt = null;

    #[ORM\Column(name: 'store_path', type: Types::STRING, length: 255, nullable: true)]
    private ?string $storePath = null;

    #[ORM\Column(name: 'excluded_database_tables', type: Types::STRING, length: 255, nullable: true)]
    private ?string $excludedDatabaseTables = null;

    #[ORM\Column(name: 'encryption_password', type: EncryptedStringType::NAME, length: 255, nullable: true)]
    private ?string $encryptionPassword = null;

    #[ORM\Column(name: 'favourited_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $favouritedAt = null;

    #[ORM\Column(name: 'webhook_token', type: Types::STRING, length: 64, nullable: true)]
    private ?string $webhookToken = null;

    #[ORM\Column(name: 'run_webhook_last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $runWebhookLastUsedAt = null;

    #[ORM\Column(name: 'database_type', type: Types::STRING, length: 255, nullable: true)]
    private ?string $databaseType = null;

    #[ORM\Column(name: 'database_host', type: Types::STRING, length: 255, nullable: true)]
    private ?string $databaseHost = null;

    #[ORM\Column(name: 'database_port', type: Types::INTEGER, nullable: true)]
    private ?int $databasePort = null;

    /**
     * Scripts lancés avant ou après la sauvegarde.
     *
     * @var Collection<int, Script>
     */
    #[ORM\ManyToMany(targetEntity: Script::class)]
    #[ORM\JoinTable(name: 'backup_task_script')]
    #[ORM\JoinColumn(name: 'backup_task_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'script_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $scripts;

    /**
     * Liens vers les flux de notification. La table de liaison a sa propre clé et ses
     * horodatages, d'où une entité intermédiaire.
     *
     * @var Collection<int, BackupTaskNotificationStream>
     */
    #[ORM\OneToMany(targetEntity: BackupTaskNotificationStream::class, mappedBy: 'backupTask', cascade: ['persist'], orphanRemoval: true)]
    private Collection $notificationStreamLinks;

    public function __construct()
    {
        $this->scripts = new ArrayCollection();
        $this->notificationStreamLinks = new ArrayCollection();
    }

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getSourcePath(): ?string
    {
        return $this->sourcePath;
    }

    public function setSourcePath(?string $sourcePath): static
    {
        $this->sourcePath = $sourcePath;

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

    public function getBackupDestination(): BackupDestination
    {
        return $this->backupDestination;
    }

    public function setBackupDestination(BackupDestination $backupDestination): static
    {
        $this->backupDestination = $backupDestination;

        return $this;
    }

    public function getRemoteServer(): ?RemoteServer
    {
        return $this->remoteServer;
    }

    public function setRemoteServer(?RemoteServer $remoteServer): static
    {
        $this->remoteServer = $remoteServer;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getFrequency(): ?string
    {
        return $this->frequency;
    }

    public function setFrequency(?string $frequency): static
    {
        $this->frequency = $frequency;

        return $this;
    }

    public function getCustomCronExpression(): ?string
    {
        return $this->customCronExpression;
    }

    public function setCustomCronExpression(?string $customCronExpression): static
    {
        $this->customCronExpression = $customCronExpression;

        return $this;
    }

    public function getLastRunAt(): ?\DateTimeImmutable
    {
        return $this->lastRunAt;
    }

    public function setLastRunAt(?\DateTimeImmutable $lastRunAt): static
    {
        $this->lastRunAt = $lastRunAt;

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

    public function getTimeToRunAt(): ?string
    {
        return $this->timeToRunAt;
    }

    public function setTimeToRunAt(?string $timeToRunAt): static
    {
        $this->timeToRunAt = $timeToRunAt;

        return $this;
    }

    public function getLastScheduledWeeklyRunAt(): ?\DateTimeImmutable
    {
        return $this->lastScheduledWeeklyRunAt;
    }

    public function setLastScheduledWeeklyRunAt(?\DateTimeImmutable $lastScheduledWeeklyRunAt): static
    {
        $this->lastScheduledWeeklyRunAt = $lastScheduledWeeklyRunAt;

        return $this;
    }

    public function getWeeklyDay(): ?int
    {
        return $this->weeklyDay;
    }

    public function setWeeklyDay(?int $weeklyDay): static
    {
        $this->weeklyDay = $weeklyDay;

        return $this;
    }

    public function getMaximumBackupsToKeep(): int
    {
        return $this->maximumBackupsToKeep;
    }

    public function setMaximumBackupsToKeep(int $maximumBackupsToKeep): static
    {
        $this->maximumBackupsToKeep = $maximumBackupsToKeep;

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

    public function getDatabaseName(): ?string
    {
        return $this->databaseName;
    }

    public function setDatabaseName(?string $databaseName): static
    {
        $this->databaseName = $databaseName;

        return $this;
    }

    public function getPausedAt(): ?\DateTimeImmutable
    {
        return $this->pausedAt;
    }

    public function setPausedAt(?\DateTimeImmutable $pausedAt): static
    {
        $this->pausedAt = $pausedAt;

        return $this;
    }

    public function getAppendedFileName(): ?string
    {
        return $this->appendedFileName;
    }

    public function setAppendedFileName(?string $appendedFileName): static
    {
        $this->appendedFileName = $appendedFileName;

        return $this;
    }

    public function getLastScriptUpdateAt(): ?\DateTimeImmutable
    {
        return $this->lastScriptUpdateAt;
    }

    public function setLastScriptUpdateAt(?\DateTimeImmutable $lastScriptUpdateAt): static
    {
        $this->lastScriptUpdateAt = $lastScriptUpdateAt;

        return $this;
    }

    public function getStorePath(): ?string
    {
        return $this->storePath;
    }

    public function setStorePath(?string $storePath): static
    {
        $this->storePath = $storePath;

        return $this;
    }

    public function getExcludedDatabaseTables(): ?string
    {
        return $this->excludedDatabaseTables;
    }

    public function setExcludedDatabaseTables(?string $excludedDatabaseTables): static
    {
        $this->excludedDatabaseTables = $excludedDatabaseTables;

        return $this;
    }

    public function getEncryptionPassword(): ?string
    {
        return $this->encryptionPassword;
    }

    public function setEncryptionPassword(?string $encryptionPassword): static
    {
        $this->encryptionPassword = $encryptionPassword;

        return $this;
    }

    public function getFavouritedAt(): ?\DateTimeImmutable
    {
        return $this->favouritedAt;
    }

    public function setFavouritedAt(?\DateTimeImmutable $favouritedAt): static
    {
        $this->favouritedAt = $favouritedAt;

        return $this;
    }

    public function getWebhookToken(): ?string
    {
        return $this->webhookToken;
    }

    public function setWebhookToken(?string $webhookToken): static
    {
        $this->webhookToken = $webhookToken;

        return $this;
    }

    public function getRunWebhookLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->runWebhookLastUsedAt;
    }

    public function setRunWebhookLastUsedAt(?\DateTimeImmutable $runWebhookLastUsedAt): static
    {
        $this->runWebhookLastUsedAt = $runWebhookLastUsedAt;

        return $this;
    }

    public function getDatabaseType(): ?string
    {
        return $this->databaseType;
    }

    public function setDatabaseType(?string $databaseType): static
    {
        $this->databaseType = $databaseType;

        return $this;
    }

    public function getDatabaseHost(): ?string
    {
        return $this->databaseHost;
    }

    public function setDatabaseHost(?string $databaseHost): static
    {
        $this->databaseHost = $databaseHost;

        return $this;
    }

    public function getDatabasePort(): ?int
    {
        return $this->databasePort;
    }

    public function setDatabasePort(?int $databasePort): static
    {
        $this->databasePort = $databasePort;

        return $this;
    }

    /**
     * Copie non enregistrée de la tâche, comme replicate() dans Laravel : sans identifiant,
     * dates de création, scripts ni flux de notification. Laravel gardait le jeton du
     * webhook, partagé alors par les deux tâches, et l'état des exécutions : la copie reçoit
     * son propre jeton et part prête, sans exécution.
     */
    public function copy(): self
    {
        $copy = clone $this;
        $copy->id = null;
        $copy->createdAt = null;
        $copy->updatedAt = null;
        $copy->scripts = new ArrayCollection();
        $copy->notificationStreamLinks = new ArrayCollection();
        $copy->webhookToken = self::generateWebhookToken();
        $copy->status = self::STATUS_READY;
        $copy->lastRunAt = null;
        $copy->lastScheduledWeeklyRunAt = null;
        $copy->lastScriptUpdateAt = null;
        $copy->runWebhookLastUsedAt = null;

        return $copy;
    }

    /**
     * Jeton de 64 caractères alphanumériques, comme Str::random(64) dans Laravel.
     */
    public static function generateWebhookToken(): string
    {
        $token = '';
        for ($i = 0; $i < 64; ++$i) {
            $token .= self::TOKEN_ALPHABET[random_int(0, 61)];
        }

        return $token;
    }

    #[ORM\PrePersist]
    public function initializeWebhookToken(): void
    {
        if (null === $this->webhookToken || '' === $this->webhookToken) {
            $this->webhookToken = self::generateWebhookToken();
        }
    }

    #[ORM\PrePersist]
    public function initializeWeeklyDay(): void
    {
        if (self::FREQUENCY_WEEKLY === $this->frequency && null === $this->weeklyDay) {
            $this->weeklyDay = (int) Clock::get()->now()->setTimezone(new \DateTimeZone('UTC'))->format('w');
        }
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
     * @return Collection<int, Script>
     */
    public function getScripts(): Collection
    {
        return $this->scripts;
    }

    public function addScript(Script $script): static
    {
        if (!$this->scripts->contains($script)) {
            $this->scripts->add($script);
        }

        return $this;
    }

    public function removeScript(Script $script): static
    {
        $this->scripts->removeElement($script);

        return $this;
    }

    /**
     * @return list<NotificationStream>
     */
    public function getNotificationStreams(): array
    {
        return array_values($this->notificationStreamLinks->map(
            static fn (BackupTaskNotificationStream $link): NotificationStream => $link->getNotificationStream(),
        )->toArray());
    }

    public function addNotificationStream(NotificationStream $notificationStream): static
    {
        foreach ($this->notificationStreamLinks as $link) {
            if ($link->getNotificationStream() === $notificationStream) {
                return $this;
            }
        }
        $this->notificationStreamLinks->add(
            (new BackupTaskNotificationStream())->setBackupTask($this)->setNotificationStream($notificationStream),
        );

        return $this;
    }

    public function removeNotificationStream(NotificationStream $notificationStream): static
    {
        foreach ($this->notificationStreamLinks as $link) {
            if ($link->getNotificationStream() === $notificationStream) {
                $this->notificationStreamLinks->removeElement($link);
            }
        }

        return $this;
    }

    public function isPaused(): bool
    {
        return $this->pausedAt instanceof \DateTimeImmutable;
    }

    /**
     * @return list<Script>
     */
    public function getPrebackupScripts(): array
    {
        return array_values($this->scripts->filter(static fn (Script $script): bool => Script::TYPE_PRESCRIPT === $script->getType())->toArray());
    }

    /**
     * @return list<Script>
     */
    public function getPostbackupScripts(): array
    {
        return array_values($this->scripts->filter(static fn (Script $script): bool => Script::TYPE_POSTSCRIPT === $script->getType())->toArray());
    }

    public static function getAuditClass(): string
    {
        return 'App\\Models\\BackupTask';
    }

    public static function getExcludedFromAuditing(): array
    {
        return [
            'status',
            'run_webhook_last_used_at',
            'favourited_at',
            'paused_at',
        ];
    }
}
