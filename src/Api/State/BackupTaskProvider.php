<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Input\BackupTaskInput;
use App\Api\Pagination\Paginator;
use App\Api\Resource\BackupTaskResource;
use App\Entity\BackupTask;
use App\Manager\BackupTaskManager;
use App\Ui\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class BackupTaskProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskManager $backupTaskManager,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        $user = $this->lookup->user();
        if ($operation instanceof CollectionOperationInterface) {
            \assert($context['request'] instanceof Request);

            return Paginator::fromRequest($context['request'], fn (int $page, int $perPage): Page => $this->backupTaskManager->paginateByIdForUser($user, $page, $perPage), BackupTask::class, static fn (BackupTask $task): BackupTaskResource => BackupTaskResource::fromEntity($task, $user));
        }

        $task = $this->lookup->find($this->backupTaskManager, $uriVariables['id'] ?? null);
        if (null === $task) {
            return null;
        }
        [$attribute] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $task, ApiProblem::message(Response::HTTP_FORBIDDEN, 'Unauthorized'));

        return match (true) {
            $operation instanceof Put => BackupTaskInput::fromEntity($task),
            $operation instanceof Delete => $task,
            default => BackupTaskResource::fromEntity($task, $user),
        };
    }
}
