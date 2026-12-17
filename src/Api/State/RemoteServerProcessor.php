<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Api\Input\RemoteServerInput;
use App\Api\Resource\RemoteServerResource;
use App\Entity\RemoteServer;
use App\Manager\RemoteServerManager;

/**
 * @implements ProcessorInterface<RemoteServerInput|RemoteServer, RemoteServerResource|null>
 */
final readonly class RemoteServerProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private RemoteServerManager $remoteServerManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?RemoteServerResource
    {
        if ($operation instanceof Delete) {
            \assert($data instanceof RemoteServer);
            $this->remoteServerManager->remove($data);

            return null;
        }

        \assert($data instanceof RemoteServerInput);
        $server = $data->entity() ?? new RemoteServer()
            ->setUser($this->lookup->user())
            ->setConnectivityStatus(RemoteServer::STATUS_UNKNOWN);
        $data->applyTo($server);
        $this->remoteServerManager->save($server);

        return RemoteServerResource::fromEntity($server);
    }
}
