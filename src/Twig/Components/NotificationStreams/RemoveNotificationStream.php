<?php

declare(strict_types=1);

namespace App\Twig\Components\NotificationStreams;

use App\Entity\NotificationStream;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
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
    public function delete(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->stream);

        $entityManager->remove($this->stream);
        $entityManager->flush();
        $this->addFlash('success', $translator->trans('Notification stream has been removed.'));

        return $this->redirectToRoute('notification-streams.index');
    }
}
