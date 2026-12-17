<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Api\ApiProblem;
use App\Api\State\BackupTaskStatusProvider;
use App\Entity\BackupTask;

#[ApiResource(
    shortName: 'BackupTaskStatus',
    operations: [new Get(uriTemplate: '/backup-tasks/{id}/status')],
    provider: BackupTaskStatusProvider::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Backup task not found'],
    ],
)]
final readonly class BackupTaskStatusResource
{
    public function __construct(
        public int $id,
        public string $status,
    ) {
    }

    public static function fromEntity(BackupTask $task): self
    {
        return new self((int) $task->getId(), $task->getStatus());
    }
}
