<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Api\ApiProblem;
use App\Api\State\BackupTaskLogProcessor;
use App\Api\State\BackupTaskLogProvider;
use App\Entity\BackupTaskLog;

#[ApiResource(
    shortName: 'BackupTaskLog',
    operations: [
        new GetCollection(uriTemplate: '/backup-task-logs'),
        new Get(uriTemplate: '/backup-task-logs/{id}'),
        new Delete(uriTemplate: '/backup-task-logs/{id}'),
        // {id} est l'identifiant de la tâche.
        new Get(uriTemplate: '/backup-tasks/{id}/latest-log', name: self::LATEST_LOG, extraProperties: [
            ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Backup task not found.'],
        ]),
    ],
    provider: BackupTaskLogProvider::class,
    processor: BackupTaskLogProcessor::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Backup task log not found'],
    ],
)]
final readonly class BackupTaskLogResource
{
    public const string LATEST_LOG = 'api_backup_task_latest_log';

    public function __construct(
        public int $id,
        public int $backupTaskId,
        public string $output,
        public ?string $finishedAt,
        public string $status,
        public ?string $createdAt,
    ) {
    }

    public static function fromEntity(BackupTaskLog $log): self
    {
        return new self(
            (int) $log->getId(),
            (int) $log->getBackupTask()->getId(),
            $log->getOutput(),
            ApiDate::raw($log->getFinishedAt()),
            $log->getSuccessfulAt() instanceof \DateTimeImmutable ? 'successful' : 'failed',
            ApiDate::iso($log->getCreatedAt()),
        );
    }
}
