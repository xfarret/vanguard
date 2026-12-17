<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupDestinations;

use App\Entity\BackupDestination;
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
final class DeleteBackupDestinationForm extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public BackupDestination $destination;

    #[LiveAction]
    public function delete(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->destination);

        $entityManager->remove($this->destination);
        $entityManager->flush();

        $this->addFlash('success', $translator->trans('Backup destination has been removed.'));

        return $this->redirectToRoute('backup-destinations.index');
    }
}
