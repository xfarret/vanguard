<?php

declare(strict_types=1);

namespace App\Command;

use App\Manager\RemoteServerManager;
use App\Message\CheckRemoteServerConnection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Un contrôle par serveur, sur le transport async, toutes les six heures comme dans Laravel.
 */
#[AsCommand(name: 'vanguard:verify-connection-to-remote-servers', description: 'Verifies if Vanguard can establish connections with remote servers.')]
#[AsCronTask('0 */6 * * *')]
final readonly class VerifyRemoteServersConnectionCommand
{
    public function __construct(
        private RemoteServerManager $remoteServerManager,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $servers = $this->remoteServerManager->findAll();
        if ([] === $servers) {
            $io->info('No remote servers found. Exiting...');

            return 0;
        }

        foreach ($servers as $server) {
            $this->bus->dispatch(new CheckRemoteServerConnection((int) $server->getId()));
        }
        $io->info(\sprintf('Dispatched %d remote server connection checks.', \count($servers)));

        return 0;
    }
}
