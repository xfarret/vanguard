<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Input\RemoteServerInput;
use App\Api\Pagination\Paginator;
use App\Api\Resource\RemoteServerResource;
use App\Entity\RemoteServer;
use App\Manager\RemoteServerManager;
use App\Ui\Page;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class RemoteServerProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private RemoteServerManager $remoteServerManager,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $user = $this->lookup->user();
            \assert($context['request'] instanceof Request);

            return Paginator::fromRequest($context['request'], fn (int $page, int $perPage): Page => $this->remoteServerManager->paginateByIdForUser($user, $page, $perPage), RemoteServer::class, RemoteServerResource::fromEntity(...));
        }

        $server = $this->lookup->find($this->remoteServerManager, $uriVariables['id'] ?? null);
        if (null === $server) {
            return null;
        }
        [$attribute] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $server, ApiProblem::message(Response::HTTP_FORBIDDEN, 'Unauthorized'));

        return match (true) {
            $operation instanceof Put => RemoteServerInput::fromEntity($server),
            $operation instanceof Delete => $server,
            default => RemoteServerResource::fromEntity($server),
        };
    }
}
