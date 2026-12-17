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
use App\Manager\NotificationStreamManager;
use App\Ui\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class NotificationStreamProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private NotificationStreamManager $notificationStreamManager,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $user = $this->lookup->user();
            \assert($context['request'] instanceof Request);

            return Paginator::fromRequest($context['request'], fn (int $page, int $perPage): Page => $this->notificationStreamManager->paginateByIdForUser($user, $page, $perPage), NotificationStream::class, NotificationStreamResource::fromEntity(...));
        }

        $stream = $this->lookup->find($this->notificationStreamManager, $uriVariables['id'] ?? null);
        if (null === $stream) {
            return null;
        }
        [$attribute, $verb] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $stream, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', "You are not authorized to {$verb} this notification stream"));

        return $operation instanceof Put || $operation instanceof Delete ? $stream : NotificationStreamResource::fromEntity($stream);
    }
}
