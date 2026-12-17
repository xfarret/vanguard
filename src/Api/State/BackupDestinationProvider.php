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
use App\Repository\BackupDestinationRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class BackupDestinationProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupDestinationRepository $destinations,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $query = $this->destinations->createQueryBuilder('d')
                ->andWhere('d.user = :user')
                ->setParameter('user', $this->lookup->user())
                ->orderBy('d.id');
            \assert($context['request'] instanceof Request);

            return Paginator::fromQuery($query, $context['request'], BackupDestinationResource::fromEntity(...));
        }

        $destination = $this->lookup->find(BackupDestination::class, $uriVariables['id'] ?? null);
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
