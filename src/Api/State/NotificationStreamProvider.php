<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Pagination\Paginator;
use App\Api\Resource\NotificationStreamResource;
use App\Entity\NotificationStream;
use App\Repository\NotificationStreamRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class NotificationStreamProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private NotificationStreamRepository $streams,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $query = $this->streams->createQueryBuilder('n')
                ->andWhere('n.user = :user')
                ->setParameter('user', $this->lookup->user())
                ->orderBy('n.id');
            \assert($context['request'] instanceof Request);

            return Paginator::fromQuery($query, $context['request'], NotificationStreamResource::fromEntity(...));
        }

        $stream = $this->lookup->find(NotificationStream::class, $uriVariables['id'] ?? null);
        if (null === $stream) {
            return null;
        }
        [$attribute, $verb] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $stream, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', "You are not authorized to {$verb} this notification stream"));

        return $operation instanceof Put || $operation instanceof Delete ? $stream : NotificationStreamResource::fromEntity($stream);
    }
}
