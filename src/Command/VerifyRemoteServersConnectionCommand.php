<?php

declare(strict_types=1);

namespace App\Command;

use App\Message\CheckRemoteServerConnection;
use App\Repository\RemoteServerRepository;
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
        private RemoteServerRepository $servers,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $servers = $this->servers->findBy([], ['id' => 'ASC']);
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
