<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Api\ApiProblem;
use App\Api\Input\BackupTaskInput;
use App\Api\State\BackupTaskProcessor;
use App\Api\State\BackupTaskProvider;
use App\Api\State\RunBackupTaskProcessor;
use App\Api\ValidationErrorFormat;
use App\Entity\BackupTask;
use App\Entity\User;
use App\Helper\UserDateHelper;

/**
 * Écarts voulus avec BackupTaskResource de Laravel, qui renvoyait toujours 0 et null :
 * notification_streams_count compte les flux de la tâche, storage.appended_filename
 * donne le suffixe du fichier.
 */
#[ApiResource(
    shortName: 'BackupTask',
    operations: [
        new GetCollection(uriTemplate: '/backup-tasks'),
        new Get(uriTemplate: '/backup-tasks/{id}'),
        new Post(uriTemplate: '/backup-tasks', input: BackupTaskInput::class),
        new Put(uriTemplate: '/backup-tasks/{id}', input: BackupTaskInput::class),
        new Delete(uriTemplate: '/backup-tasks/{id}'),
        // Les contrôles de RunBackupTaskController (limite, 404, 403, 409) sont faits
        // dans cet ordre par le processor.
        new Post(uriTemplate: '/backup-tasks/{id}/run', status: 202, input: false, output: false, read: false, processor: RunBackupTaskProcessor::class),
    ],
    provider: BackupTaskProvider::class,
    processor: BackupTaskProcessor::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['message' => 'Backup task not found'],
        ValidationErrorFormat::KEY => ValidationErrorFormat::GIVEN_DATA,
    ],
)]
final readonly class BackupTaskResource
{
    /**
     * @param array{path: ?string, type: string, database_name: ?string, excluded_tables: ?string}                   $source
     * @param array{type: ?string, host: ?string, port: ?int}                                                        $databaseConnection
     * @param array{frequency: ?string, scheduled_utc_time: ?string, scheduled_local_time: ?string, custom_cron: ?string} $schedule
     * @param array{max_backups: int, appended_filename: ?string, path: ?string}                                     $storage
     */
    public function __construct(
        public int $id,
        public int $userId,
        public ?int $remoteServerId,
        public int $backupDestinationId,
        public string $label,
        public ?string $description,
        public array $source,
        public array $databaseConnection,
        public array $schedule,
        public array $storage,
        public int $notificationStreamsCount,
        public string $status,
        public bool $hasEncryptionPassword,
        public ?string $lastRunLocalTime,
        public ?string $lastRunUtcTime,
        public ?string $pausedAt,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {
    }

    /**
     * @param User $viewer utilisateur de la requête, pour les heures locales
     */
    public static function fromEntity(BackupTask $task, User $viewer): self
    {
        $lastRun = $task->getLastRunAt();

        return new self(
            (int) $task->getId(),
            (int) $task->getUser()->getId(),
            $task->getRemoteServer()?->getId(),
            (int) $task->getBackupDestination()->getId(),
            $task->getLabel(),
            $task->getDescription(),
            [
                'path' => $task->getSourcePath(),
                'type' => $task->getType(),
                'database_name' => $task->getDatabaseName(),
                'excluded_tables' => $task->getExcludedDatabaseTables(),
            ],
            [
                'type' => $task->getDatabaseType(),
                'host' => $task->getDatabaseHost(),
                'port' => $task->getDatabasePort(),
            ],
            [
                'frequency' => $task->getFrequency(),
                'scheduled_utc_time' => $task->getTimeToRunAt(),
                'scheduled_local_time' => UserDateHelper::localTime($task->getTimeToRunAt(), $viewer),
                'custom_cron' => $task->getCustomCronExpression(),
            ],
            [
                'max_backups' => $task->getMaximumBackupsToKeep(),
                'appended_filename' => $task->getAppendedFileName(),
                'path' => $task->getStorePath(),
            ],
            \count($task->getNotificationStreams()),
            $task->getStatus(),
            null !== $task->getEncryptionPassword(),
            $lastRun instanceof \DateTimeImmutable ? UserDateHelper::format($lastRun, $viewer, 'd MMMM y HH:mm') : null,
            ApiDate::iso($lastRun),
            ApiDate::raw($task->getPausedAt()),
            ApiDate::iso($task->getCreatedAt()),
            ApiDate::iso($task->getUpdatedAt()),
        );
    }
}
