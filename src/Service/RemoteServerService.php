<?php

declare(strict_types=1);

namespace App\Service;

use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Model\ServerSettings;
use App\Entity\RemoteServer;
use App\Entity\User;
use App\Form\RemoteServerData;
use App\Manager\RemoteServerManager;
use App\Message\CheckRemoteServerConnection;
use App\Message\RemoveRemoteServer;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

readonly class RemoteServerService
{
    public function __construct(
        private RemoteServerManager $remoteServerManager,
        private ConnectionChecker $checker,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Sans utilisateur ni port SSH, la connexion n'est pas testée, comme dans Laravel.
     *
     * @return string|null message d'erreur, ou null quand la connexion réussit
     */
    public function testConnection(RemoteServerData $data): ?string
    {
        if (null === $data->port || null === $data->username || '' === $data->username) {
            return null;
        }

        try {
            $this->checker->checkServer(new ServerSettings($data->ipAddress, $data->port, $data->username));

            return null;
        } catch (BackupException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Le serveur est enregistré après un test de connexion réussi : il est en ligne.
     */
    public function create(RemoteServerData $data, User $user): RemoteServer
    {
        $server = $data->applyTo(new RemoteServer()->setUser($user))
            ->setConnectivityStatus(RemoteServer::STATUS_ONLINE)
            ->setLastConnectedAt($this->clock->now());
        $this->remoteServerManager->save($server);

        return $server;
    }

    public function update(RemoteServer $server, RemoteServerData $data): void
    {
        $data->applyTo($server);
        $this->remoteServerManager->flush();
    }

    /**
     * Le worker supprime le serveur et retire la clé de Vanguard. En attendant, le serveur
     * n'apparaît plus dans l'interface.
     */
    public function markForDeletion(RemoteServer $server): void
    {
        $server->setMarkedForDeletionAt($this->clock->now());
        $this->remoteServerManager->flush();
        $this->bus->dispatch(new RemoveRemoteServer((int) $server->getId()));
    }

    public function checkConnection(RemoteServer $server): void
    {
        $server->setConnectivityStatus(RemoteServer::STATUS_CHECKING);
        $this->remoteServerManager->flush();
        $this->bus->dispatch(new CheckRemoteServerConnection((int) $server->getId()));
    }
}
