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
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Repository\BackupTaskLogRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class BackupTaskLogProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskLogRepository $logs,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $query = $this->logs->createQueryBuilder('l')
                ->innerJoin('l.backupTask', 't')
                ->andWhere('t.user = :user')
                ->setParameter('user', $this->lookup->user())
                ->orderBy('l.id');
            \assert($context['request'] instanceof Request);

            return Paginator::fromQuery($query, $context['request'], BackupTaskLogResource::fromEntity(...));
        }

        if (BackupTaskLogResource::LATEST_LOG === $operation->getName()) {
            return $this->latestLog($uriVariables['id'] ?? null);
        }

        $log = $this->lookup->find(BackupTaskLog::class, $uriVariables['id'] ?? null);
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
        $task = $this->lookup->find(BackupTask::class, $taskId);
        if (null === $task) {
            return null;
        }
        $this->lookup->denyUnlessGranted('view', $task, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', 'You are not authorized to view this backup task.'));
        $log = $this->logs->findOneBy(['backupTask' => $task], ['createdAt' => 'DESC', 'id' => 'DESC']);
        if (null === $log) {
            throw ApiProblem::error(Response::HTTP_NOT_FOUND, 'Not Found', 'No logs found for this backup task.');
        }

        return BackupTaskLogResource::fromEntity($log);
    }
}
