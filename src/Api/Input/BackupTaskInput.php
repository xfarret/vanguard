<?php

declare(strict_types=1);

namespace App\Api\Input;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Champs de BackupTaskController::validateBackupTask(). Le serveur et la destination
 * doivent appartenir à l'utilisateur : BackupTaskProcessor le vérifie ensuite, comme
 * validateUserOwnership(). Les champs isolated_username et isolated_password, sans colonne
 * dans la table, sont ignorés.
 */
final class BackupTaskInput
{
    #[Assert\NotNull]
    public ?int $remoteServerId = null;

    #[Assert\NotNull]
    public ?int $backupDestinationId = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    public ?string $description = null;

    #[Assert\When('this.type == "files"', constraints: [new Assert\NotBlank()])]
    public ?string $sourcePath = null;

    #[Assert\NotBlank]
    #[Assert\Choice(choices: [BackupTask::FREQUENCY_DAILY, BackupTask::FREQUENCY_WEEKLY])]
    public ?string $frequency = null;

    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $maximumBackupsToKeep = null;

    #[Assert\NotBlank]
    #[Assert\Choice(choices: [BackupTask::TYPE_FILES, BackupTask::TYPE_DATABASE])]
    public ?string $type = null;

    #[Assert\When('this.type == "database"', constraints: [new Assert\NotBlank()])]
    public ?string $databaseName = null;

    #[Assert\Choice(choices: ['mysql', 'postgresql'])]
    public ?string $databaseType = null;

    #[Assert\Length(max: 255)]
    #[Assert\Regex('/^[A-Za-z0-9._:-]+$/')]
    public ?string $databaseHost = null;

    #[Assert\Range(min: 1, max: 65535)]
    public ?int $databasePort = null;

    public ?string $appendedFileName = null;

    public ?string $storePath = null;

    public ?string $excludedDatabaseTables = null;

    public ?string $encryptionPassword = null;

    #[Assert\When('this.customCronExpression in [null, ""]', constraints: [new Assert\NotBlank()])]
    #[Assert\Regex('/^([01]\d|2[0-3]):[0-5]\d$/')]
    public ?string $timeToRunAt = null;

    #[Assert\When('this.timeToRunAt in [null, ""]', constraints: [new Assert\NotBlank()])]
    public ?string $customCronExpression = null;

    private ?BackupTask $task = null;

    /**
     * Valeurs actuelles de la tâche, que la requête PUT remplace champ par champ.
     */
    public static function fromEntity(BackupTask $task): self
    {
        $input = new self();
        $input->task = $task;
        $input->remoteServerId = $task->getRemoteServer()?->getId();
        $input->backupDestinationId = $task->getBackupDestination()->getId();
        $input->label = $task->getLabel();
        $input->description = $task->getDescription();
        $input->sourcePath = $task->getSourcePath();
        $input->frequency = $task->getFrequency();
        $input->maximumBackupsToKeep = $task->getMaximumBackupsToKeep();
        $input->type = $task->getType();
        $input->databaseName = $task->getDatabaseName();
        $input->databaseType = $task->getDatabaseType();
        $input->databaseHost = $task->getDatabaseHost();
        $input->databasePort = $task->getDatabasePort();
        $input->appendedFileName = $task->getAppendedFileName();
        $input->storePath = $task->getStorePath();
        $input->excludedDatabaseTables = $task->getExcludedDatabaseTables();
        $input->encryptionPassword = $task->getEncryptionPassword();
        $input->timeToRunAt = $task->getTimeToRunAt();
        $input->customCronExpression = $task->getCustomCronExpression();

        return $input;
    }

    public function entity(): ?BackupTask
    {
        return $this->task;
    }

    public function applyTo(BackupTask $task, RemoteServer $server, BackupDestination $destination): BackupTask
    {
        return $task->setRemoteServer($server)
            ->setBackupDestination($destination)
            ->setLabel((string) $this->label)
            ->setDescription($this->description)
            ->setSourcePath($this->sourcePath)
            ->setFrequency($this->frequency)
            ->setMaximumBackupsToKeep((int) $this->maximumBackupsToKeep)
            ->setType((string) $this->type)
            ->setDatabaseName($this->databaseName)
            ->setDatabaseType($this->databaseType)
            ->setDatabaseHost($this->databaseHost)
            ->setDatabasePort($this->databasePort)
            ->setAppendedFileName($this->appendedFileName)
            ->setStorePath($this->storePath)
            ->setExcludedDatabaseTables($this->excludedDatabaseTables)
            ->setEncryptionPassword($this->encryptionPassword)
            ->setTimeToRunAt($this->timeToRunAt)
            ->setCustomCronExpression($this->customCronExpression);
    }
}
