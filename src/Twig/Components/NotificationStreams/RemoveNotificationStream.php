<?php

declare(strict_types=1);

namespace App\Twig\Components\NotificationStreams;

use App\Entity\NotificationStream;
use App\Manager\NotificationStreamManager;
use App\Security\OwnerVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class RemoveNotificationStream extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public NotificationStream $stream;

    #[LiveAction]
    public function delete(NotificationStreamManager $notificationStreamManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->stream);

        $notificationStreamManager->remove($this->stream);
        $this->addFlash('success', $translator->trans('Notification stream has been removed.'));

        return $this->redirectToRoute('notification-streams.index');
    }
}
