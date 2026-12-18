<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\Entity\RemoteServer;
use App\Security\OwnerVoter;
use App\Service\RemoteServerService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Le serveur est marqué pour suppression, puis le message RemoveRemoteServer retire la clé
 * SSH et supprime le serveur (RemoteServer::removeServer() de Laravel).
 */
#[AsLiveComponent]
final class DeleteRemoteServerForm extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public RemoteServer $server;

    #[LiveAction]
    public function delete(RemoteServerService $remoteServerService, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->server);

        $remoteServerService->markForDeletion($this->server);

        $this->addFlash('success', $translator->trans('Remote server will be removed shortly.'));

        return $this->redirectToRoute('remote-servers.index');
    }
}
