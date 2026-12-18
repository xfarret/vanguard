<?php

declare(strict_types=1);

namespace App\Service;

use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Model\ServerSettings;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SshConnector;
use App\Entity\RemoteServer;
use App\Entity\User;
use App\Form\RemoteServerData;
use App\Mail\EmailFactory;
use App\Manager\RemoteServerManager;
use App\Message\CheckRemoteServerConnection;
use App\Message\RemoveRemoteServer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

readonly class RemoteServerService
{
    private const int CONNECTION_TIMEOUT = 30;

    public function __construct(
        private RemoteServerManager $remoteServerManager,
        private ConnectionChecker $checker,
        private VanguardService $vanguardService,
        private SshConnector $connector,
        private RemoteCommands $commands,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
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

    /**
     * Retire la clé de Vanguard du serveur, prévient l'utilisateur du résultat, puis
     * supprime le serveur.
     */
    public function remove(RemoteServer $server): void
    {
        try {
            $publicKey = $this->vanguardService->getPublicKey() ?? throw new BackupException('Unable to read the SSH public key of Vanguard.');
            $sftp = $this->connector->connect($server->getIpAddress(), (int) $server->getPort(), $server->getUsername(), self::CONNECTION_TIMEOUT);
            $this->commands->removeAuthorizedKey($sftp, $publicKey);
            $this->logger->info('SSH key removed from server: {label}', ['label' => $server->getLabel()]);
            $this->mailer->send($this->emailFactory->sshKeyRemoved($server));
        } catch (BackupException $exception) {
            $this->logger->error('Failed to remove SSH key from server: {label}. Error: {error}', ['label' => $server->getLabel(), 'error' => $exception->getMessage()]);
            $this->mailer->send($this->emailFactory->sshKeyRemovalFailed($server, $exception->getMessage()));
        }

        $this->logger->info('Removing server.', ['server_id' => $server->getId()]);
        $this->remoteServerManager->remove($server);
    }
}
