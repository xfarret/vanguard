<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Manager\BackupTaskManager;
use App\Security\OwnerVoter;
use App\Service\RemoteServerService;
use App\Twig\Components\Toasts;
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
        private readonly BackupTaskManager $backupTaskManager,
        private readonly RemoteServerService $remoteServerService,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @return list<BackupTask>
     */
    public function getBackupTasks(): array
    {
        return $this->backupTaskManager->findForServer($this->server);
    }

    #[LiveAction]
    public function checkConnection(TranslatorInterface $translator): void
    {
        if (!$this->authorization->isGranted(OwnerVoter::VIEW, $this->server)) {
            throw new AccessDeniedException();
        }

        $this->remoteServerService->checkConnection($this->server);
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
