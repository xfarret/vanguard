<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Manager\RemoteServerManager;
use App\Message\RemoveRemoteServer;
use App\Service\RemoteServerService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * RemoveSSHKeyService puis RemoveServerJob de Laravel. Laravel supprimait le serveur deux
 * minutes après avoir lancé le retrait de la clé, dans un autre job : ici, le serveur est
 * supprimé une fois la clé traitée.
 */
#[AsMessageHandler]
final readonly class RemoveRemoteServerHandler
{
    public function __construct(
        private RemoteServerManager $remoteServerManager,
        private RemoteServerService $remoteServerService,
    ) {
    }

    public function __invoke(RemoveRemoteServer $message): void
    {
        $server = $this->remoteServerManager->find($message->remoteServerId);
        if (null !== $server) {
            $this->remoteServerService->remove($server);
        }
    }
}
