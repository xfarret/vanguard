<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Resource\BackupTaskStatusResource;
use App\Entity\BackupTask;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<BackupTaskStatusResource>
 */
final readonly class BackupTaskStatusProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?BackupTaskStatusResource
    {
        $task = $this->lookup->find(BackupTask::class, $uriVariables['id'] ?? null);
        if (null === $task) {
            return null;
        }
        $this->lookup->denyUnlessGranted('view', $task, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', 'You are not authorized to view this backup task'));

        return BackupTaskStatusResource::fromEntity($task);
    }
}
