<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\Entity\RemoteServer;
use App\Message\RemoveRemoteServer;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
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
    public function delete(EntityManagerInterface $entityManager, MessageBusInterface $bus, ClockInterface $clock, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->server);

        $this->server->setMarkedForDeletionAt($clock->now());
        $entityManager->flush();
        $bus->dispatch(new RemoveRemoteServer((int) $this->server->getId()));

        $this->addFlash('success', $translator->trans('Remote server will be removed shortly.'));

        return $this->redirectToRoute('remote-servers.index');
    }
}
