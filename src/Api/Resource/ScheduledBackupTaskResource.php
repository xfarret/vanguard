<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\Api\State\ScheduledBackupTaskProvider;

/**
 * GET /api/backup-tasks/upcoming : les 20 prochaines exécutions. Écart voulu : Laravel
 * listait les tâches de tous les utilisateurs, la liste ne contient plus que les siennes.
 */
#[ApiResource(
    shortName: 'ScheduledBackupTask',
    // Avant /backup-tasks/{id}, qui correspondrait aussi.
    operations: [new GetCollection(uriTemplate: '/backup-tasks/upcoming', paginationEnabled: false, routePriority: 1)],
    provider: ScheduledBackupTaskProvider::class,
)]
final readonly class ScheduledBackupTaskResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $backupTaskId,
        public string $label,
        public string $type,
        public string $nextRun,
        public string $nextRunHuman,
    ) {
    }
}
