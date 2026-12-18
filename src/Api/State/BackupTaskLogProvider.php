<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Pagination\Paginator;
use App\Api\Resource\BackupTaskLogResource;
use App\Entity\BackupTaskLog;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use App\Ui\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class BackupTaskLogProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskManager $backupTaskManager,
        private BackupTaskLogManager $backupTaskLogManager,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $user = $this->lookup->user();
            \assert($context['request'] instanceof Request);

            return Paginator::fromRequest($context['request'], fn (int $page, int $perPage): Page => $this->backupTaskLogManager->paginateByIdForUser($user, $page, $perPage), BackupTaskLog::class, BackupTaskLogResource::fromEntity(...));
        }

        if (BackupTaskLogResource::LATEST_LOG === $operation->getName()) {
            return $this->latestLog($uriVariables['id'] ?? null);
        }

        $log = $this->lookup->find($this->backupTaskLogManager, $uriVariables['id'] ?? null);
        if (null === $log) {
            return null;
        }
        [$attribute, $verb] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $log->getBackupTask(), ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', "You are not authorized to {$verb} this backup task log"));

        return $operation instanceof Delete ? $log : BackupTaskLogResource::fromEntity($log);
    }

    /**
     * BackupTaskLatestLogController.
     */
    private function latestLog(mixed $taskId): ?BackupTaskLogResource
    {
        $task = $this->lookup->find($this->backupTaskManager, $taskId);
        if (null === $task) {
            return null;
        }
        $this->lookup->denyUnlessGranted('view', $task, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', 'You are not authorized to view this backup task.'));
        $log = $this->backupTaskLogManager->findLatestForTask($task);
        if (!$log instanceof \App\Entity\BackupTaskLog) {
            throw ApiProblem::error(Response::HTTP_NOT_FOUND, 'Not Found', 'No logs found for this backup task.');
        }

        return BackupTaskLogResource::fromEntity($log);
    }
}
