<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Message\CheckRemoteServerConnection;
use App\Repository\BackupTaskRepository;
use App\Security\OwnerVoter;
use App\Twig\Components\Toasts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Ligne de la liste des serveurs, avec le bouton de test de connexion (Livewire IndexItem
 * et CheckConnectionButton). Le sujet Mercure du serveur redessine la ligne quand le statut
 * change.
 */
#[AsLiveComponent]
final class ServerRow
{
    use DefaultActionTrait;
    use Toasts;

    #[LiveProp]
    public RemoteServer $server;

    public function __construct(
        private readonly BackupTaskRepository $tasks,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @return list<BackupTask>
     */
    public function getBackupTasks(): array
    {
        return $this->tasks->findBy(['remoteServer' => $this->server], ['label' => 'ASC']);
    }

    #[LiveAction]
    public function checkConnection(EntityManagerInterface $entityManager, MessageBusInterface $bus, TranslatorInterface $translator): void
    {
        if (!$this->authorization->isGranted(OwnerVoter::VIEW, $this->server)) {
            throw new AccessDeniedException();
        }

        $this->server->setConnectivityStatus(RemoteServer::STATUS_CHECKING);
        $entityManager->flush();
        $bus->dispatch(new CheckRemoteServerConnection((int) $this->server->getId()));
        $this->toast('info', $translator->trans('Performing a connectivity check.'));
    }

    /**
     * Message Mercure RemoteServerConnectivityStatusChanged.
     */
    #[LiveAction]
    public function statusChanged(TranslatorInterface $translator): void
    {
        if (RemoteServer::STATUS_ONLINE === $this->server->getConnectivityStatus()) {
            $this->toast('success', $translator->trans('The connection to the remote server has been successfully established.'));
        } else {
            $this->toast('error', $translator->trans('The connection to the remote server could not be established.'));
        }
    }
}
