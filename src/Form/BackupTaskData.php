<?php

declare(strict_types=1);

namespace App\Form;

use App\Helper\ScheduleHelper;
use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\NotificationStream;
use App\Entity\RemoteServer;
use App\Entity\Tag;
use App\Validator\UniqueRunTimePerServer;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Données des formulaires des tâches (Livewire CreateBackupTaskForm, UpdateBackupTaskForm
 * et HasDatabaseConnectionFields). Chaque contrainte appartient au groupe de l'étape du
 * formulaire de création qui affiche le champ : « Next » ne valide que l'étape en cours.
 * L'heure et le jour sont saisis dans le fuseau de l'utilisateur, puis enregistrés en UTC.
 */
final class BackupTaskData
{
    public const array STEPS = ['step1', 'step2', 'step3', 'step4', 'step5'];

    public const array DATABASE_TYPES = [
        'Detect automatically' => '',
        'MySQL / MariaDB' => 'mysql',
        'PostgreSQL' => 'postgresql',
    ];

    private const string UNIX_PATH = '/^(\/[^\/\0]+)+\/?$/';

    private const string CRON = '/^(\*|(\*\/)?([0-5]?[0-9])([-,]([0-5]?[0-9]))*)'
        .'\s+(\*|(\*\/)?([0-1]?[0-9]|2[0-3])([-,]([0-1]?[0-9]|2[0-3]))*)'
        .'\s+(\*|(\*\/)?([1-2]?[0-9]|3[0-1])([-,]([1-2]?[0-9]|3[0-1]))*)'
        .'\s+(\*|(\*\/)?([1-9]|1[0-2])([-,]([1-9]|1[0-2]))*)'
        .'\s+(\*|(\*\/)?([0-7])([-,]([0-7]))*)$/';

    #[Assert\NotBlank(message: 'Please enter a label for the backup task.', groups: ['step1'])]
    public string $label = '';

    #[Assert\Length(max: 100, maxMessage: 'Your description must be less than 100 characters.', groups: ['step1'])]
    public ?string $description = null;

    /**
     * @var list<Tag>
     */
    public array $tags = [];

    #[Assert\NotNull(message: 'Please choose a remote server.', groups: ['step2'])]
    public ?RemoteServer $remoteServer = null;

    #[Assert\NotBlank(message: 'Please choose a backup type.', groups: ['step2'])]
    public ?string $backupType = BackupTask::TYPE_FILES;

    #[Assert\NotNull(message: 'Please choose a backup destination.', groups: ['step2'])]
    public ?BackupDestination $backupDestination = null;

    #[Assert\NotNull(message: 'Please enter the number of backups to keep.', groups: ['step2'])]
    #[Assert\GreaterThanOrEqual(0, message: 'You cannot enter a number lower than 0.', groups: ['step2'])]
    #[Assert\LessThanOrEqual(50, message: 'You cannot store more than 50 backups.', groups: ['step2'])]
    public ?int $backupsToKeep = 5;

    #[Assert\When('this.backupType == "files"', constraints: [
        new Assert\NotBlank(message: 'Please enter the source path for the backup task.'),
        new Assert\Regex(pattern: self::UNIX_PATH, message: 'The path must be a valid Unix path.'),
    ], groups: ['step3'])]
    public ?string $sourcePath = null;

    #[Assert\When('this.backupType == "database"', constraints: [new Assert\NotBlank(message: 'Please enter the name of the database.')], groups: ['step3'])]
    public ?string $databaseName = null;

    public ?string $databaseType = '';

    #[Assert\When('this.backupType == "database"', constraints: [
        new Assert\Length(max: 255),
        new Assert\Regex(pattern: '/^[A-Za-z0-9._:-]+$/', message: 'Please enter a valid host name or IP address.'),
    ], groups: ['step3'])]
    public ?string $databaseHost = null;

    #[Assert\When('this.backupType == "database"', constraints: [
        new Assert\Range(notInRangeMessage: 'The port must be between 1 and 65535.', min: 1, max: 65535),
    ], groups: ['step3'])]
    public ?int $databasePort = null;

    #[Assert\Regex(pattern: '/^([a-zA-Z0-9_]+(,[a-zA-Z0-9_]+)*)$/', message: 'The Excluded Database Tables field format is invalid.', groups: ['step3'])]
    public ?string $excludedDatabaseTables = null;

    #[Assert\Length(max: 40, maxMessage: 'The appended file name must be less than 40 characters.', groups: ['step3'])]
    #[Assert\Regex(pattern: '/^[\pL\pM\pN_-]+$/u', message: 'The appended file name may only contain letters, numbers, dashes, and underscores.', groups: ['step3'])]
    public ?string $appendedFileName = null;

    #[Assert\Regex(pattern: self::UNIX_PATH, message: 'The path must be a valid Unix path.', groups: ['step3'])]
    public ?string $storePath = null;

    public ?string $encryptionPassword = null;

    public bool $useCustomCron = false;

    #[Assert\When('!this.useCustomCron', constraints: [new Assert\NotBlank(message: 'Please choose a frequency for the backup task.')], groups: ['step4'])]
    public ?string $frequency = BackupTask::FREQUENCY_DAILY;

    #[Assert\When('!this.useCustomCron and this.frequency == "weekly"', constraints: [new Assert\NotNull(), new Assert\Range(min: 0, max: 6)], groups: ['step4'])]
    public ?int $weeklyDay;

    #[Assert\When('!this.useCustomCron', constraints: [
        new Assert\NotBlank(message: 'Please select a time to run the backup task.'),
        new Assert\Regex(pattern: '/^([01]?\d|2[0-3]):([0-5]?\d)$/', message: 'You have entered an invalid time. Please enter a time in the format HH:MM.'),
    ], groups: ['step4'])]
    public ?string $timeToRun = '00:00';

    #[Assert\When('this.useCustomCron', constraints: [
        new Assert\NotBlank(message: 'Please enter a cron expression for the backup task.'),
        new Assert\Regex(pattern: self::CRON, message: 'You have entered an invalid cron expression.'),
    ], groups: ['step4'])]
    public ?string $cronExpression = null;

    /**
     * @var list<NotificationStream>
     */
    public array $notificationStreams = [];

    private ?BackupTask $task = null;

    public function __construct(
        public readonly string $timezone = 'UTC',
    ) {
        $this->weeklyDay = (int) Clock::get()->now()->setTimezone(new \DateTimeZone($timezone))->format('w');
    }

    /**
     * @param list<Tag> $tags
     */
    public static function fromEntity(BackupTask $task, string $timezone, array $tags): self
    {
        $data = new self($timezone);
        $data->task = $task;
        $data->label = $task->getLabel();
        $data->description = $task->getDescription();
        $data->tags = $tags;
        $data->remoteServer = $task->getRemoteServer();
        $data->backupType = $task->getType();
        $data->backupDestination = $task->getBackupDestination();
        $data->backupsToKeep = $task->getMaximumBackupsToKeep();
        $data->sourcePath = $task->getSourcePath();
        $data->databaseName = $task->getDatabaseName();
        $data->databaseType = $task->getDatabaseType() ?? '';
        $data->databaseHost = $task->getDatabaseHost();
        $data->databasePort = $task->getDatabasePort();
        $data->excludedDatabaseTables = $task->getExcludedDatabaseTables();
        $data->appendedFileName = $task->getAppendedFileName();
        $data->storePath = $task->getStorePath();
        $data->useCustomCron = null !== $task->getCustomCronExpression() && '' !== $task->getCustomCronExpression();
        $data->frequency = $task->getFrequency();
        $data->cronExpression = $task->getCustomCronExpression();
        $data->notificationStreams = $task->getNotificationStreams();

        $time = $task->getTimeToRunAt();
        if (null !== $time && 1 === preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            $local = ScheduleHelper::fromUtc($time, $task->getWeeklyDay(), $timezone, Clock::get()->now());
            $data->timeToRun = $local['time'];
            $data->weeklyDay = $local['weekday'] ?? $data->weeklyDay;
        } else {
            $data->timeToRun = null;
        }

        return $data;
    }

    /**
     * Le mot de passe de chiffrement n'est remplacé que s'il est saisi. Les étiquettes et les
     * flux de notification sont enregistrés par le composant.
     */
    public function applyTo(BackupTask $task): BackupTask
    {
        $database = BackupTask::TYPE_DATABASE === $this->backupType;
        $host = trim((string) $this->databaseHost);
        $task->setLabel($this->label)
            ->setDescription($this->description ?? '')
            ->setRemoteServer($this->remoteServer)
            ->setType((string) $this->backupType)
            ->setMaximumBackupsToKeep((int) $this->backupsToKeep)
            ->setSourcePath($this->sourcePath)
            ->setDatabaseName($this->databaseName)
            ->setDatabaseType($database && '' !== $this->databaseType ? $this->databaseType : null)
            ->setDatabaseHost($database && '' !== $host ? $host : null)
            ->setDatabasePort($database ? $this->databasePort : null)
            ->setExcludedDatabaseTables($this->excludedDatabaseTables)
            ->setAppendedFileName($this->appendedFileName)
            ->setStorePath($this->storePath);
        if ($this->backupDestination instanceof \App\Entity\BackupDestination) {
            $task->setBackupDestination($this->backupDestination);
        }
        if (null !== $this->encryptionPassword && '' !== $this->encryptionPassword) {
            $task->setEncryptionPassword($this->encryptionPassword);
        }

        if ($this->useCustomCron || null === $this->timeToRun) {
            return $task->setFrequency(null)->setTimeToRunAt(null)->setWeeklyDay(null)->setCustomCronExpression($this->cronExpression);
        }

        $weekly = BackupTask::FREQUENCY_WEEKLY === $this->frequency;
        $utc = ScheduleHelper::toUtc($this->timeToRun, $weekly ? $this->weeklyDay : null, $this->timezone, Clock::get()->now());

        return $task->setFrequency($this->frequency)
            ->setTimeToRunAt($utc['time'])
            ->setWeeklyDay($utc['weekday'])
            ->setCustomCronExpression(null);
    }

    /**
     * UniqueRunTimePerServer porte sur l'entité : la contrainte est vérifiée sur une copie
     * de la tâche modifiée, et l'erreur placée sous le champ affiché.
     */
    #[Assert\Callback(groups: ['step4'])]
    public function validateRunTime(ExecutionContextInterface $context): void
    {
        if (!$this->remoteServer instanceof \App\Entity\RemoteServer || ($this->useCustomCron ? null === $this->cronExpression : null === $this->timeToRun)) {
            return;
        }

        $candidate = $this->applyTo($this->task instanceof \App\Entity\BackupTask ? clone $this->task : new BackupTask());
        $violations = $context->getValidator()->validate($candidate, new UniqueRunTimePerServer());
        foreach ($violations as $violation) {
            $context->buildViolation((string) $violation->getMessage())
                ->atPath($this->useCustomCron ? 'cronExpression' : 'timeToRun')
                ->addViolation();
        }
    }
}
