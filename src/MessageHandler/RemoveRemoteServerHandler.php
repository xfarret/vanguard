<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SshConnector;
use App\Mail\EmailFactory;
use App\Message\RemoveRemoteServer;
use App\Repository\RemoteServerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * RemoveSSHKeyService puis RemoveServerJob de Laravel. Laravel supprimait le serveur deux
 * minutes après avoir lancé le retrait de la clé, dans un autre job : ici, le serveur est
 * supprimé une fois la clé traitée.
 */
#[AsMessageHandler]
final readonly class RemoveRemoteServerHandler
{
    private const int CONNECTION_TIMEOUT = 30;

    public function __construct(
        private RemoteServerRepository $servers,
        private SshConnector $connector,
        private RemoteCommands $commands,
        private MailerInterface $mailer,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%.pub')]
        private string $publicKeyPath,
    ) {
    }

    public function __invoke(RemoveRemoteServer $message): void
    {
        $server = $this->servers->find($message->remoteServerId);
        if (null === $server) {
            return;
        }

        try {
            $publicKey = file_get_contents($this->publicKeyPath);
            if (false === $publicKey) {
                throw new BackupException('Unable to read the SSH public key of Vanguard.');
            }
            $sftp = $this->connector->connect($server->getIpAddress(), (int) $server->getPort(), $server->getUsername(), self::CONNECTION_TIMEOUT);
            $this->commands->removeAuthorizedKey($sftp, $publicKey);
            $this->logger->info('SSH key removed from server: {label}', ['label' => $server->getLabel()]);
            $this->mailer->send(EmailFactory::sshKeyRemoved($server));
        } catch (BackupException $exception) {
            $this->logger->error('Failed to remove SSH key from server: {label}. Error: {error}', ['label' => $server->getLabel(), 'error' => $exception->getMessage()]);
            $this->mailer->send(EmailFactory::sshKeyRemovalFailed($server, $exception->getMessage()));
        }

        $this->logger->info('Removing server.', ['server_id' => $server->getId()]);
        $this->entityManager->remove($server);
        $this->entityManager->flush();
    }
}
