<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Input\BackupDestinationInput;
use App\Api\Pagination\Paginator;
use App\Api\Resource\BackupDestinationResource;
use App\Entity\BackupDestination;
use App\Manager\BackupDestinationManager;
use App\Ui\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class BackupDestinationProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupDestinationManager $backupDestinationManager,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $user = $this->lookup->user();
            \assert($context['request'] instanceof Request);

            return Paginator::fromRequest($context['request'], fn (int $page, int $perPage): Page => $this->backupDestinationManager->paginateByIdForUser($user, $page, $perPage), BackupDestination::class, BackupDestinationResource::fromEntity(...));
        }

        $destination = $this->lookup->find($this->backupDestinationManager, $uriVariables['id'] ?? null);
        if (null === $destination) {
            return null;
        }
        [$attribute, $verb] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $destination, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', "You are not authorized to {$verb} this backup destination"));

        return match (true) {
            $operation instanceof Put => BackupDestinationInput::fromEntity($destination),
            $operation instanceof Delete => $destination,
            default => BackupDestinationResource::fromEntity($destination),
        };
    }
}
