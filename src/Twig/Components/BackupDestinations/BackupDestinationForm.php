<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupDestinations;

use App\Entity\BackupDestination;
use App\Entity\User;
use App\Form\BackupDestinationData;
use App\Form\BackupDestinationType;
use App\Security\OwnerVoter;
use App\Service\BackupDestinationService;
use App\Service\VanguardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Création et modification d'une destination (Livewire CreateBackupDestinationForm et
 * UpdateBackupDestinationForm, qui ne diffèrent que par leurs textes).
 */
#[AsLiveComponent]
final class BackupDestinationForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public ?BackupDestination $destination = null;

    public function __construct(
        private readonly VanguardService $vanguardService,
        private readonly BackupDestinationService $backupDestinationService,
    ) {
    }

    public function getSelectedType(): string
    {
        $type = $this->formValues['type'] ?? null;

        return \is_string($type) ? $type : '';
    }

    /**
     * Commande qui autorise la clé de Vanguard sur le serveur SFTP.
     */
    public function getAuthorizeKeyCommand(): ?string
    {
        return $this->vanguardService->getAuthorizeKeyCommand();
    }

    #[LiveAction]
    public function submit(TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($this->destination instanceof \App\Entity\BackupDestination) {
            $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->destination);
        }

        $this->submitForm();
        $data = $this->getForm()->getData();
        $user = $this->getUser();
        if (!$data instanceof BackupDestinationData || !$user instanceof User) {
            throw new \LogicException('Le formulaire rend les données de la destination et la page demande un utilisateur connecté.');
        }

        $message = $this->destination instanceof \App\Entity\BackupDestination ? 'Backup destination has been updated.' : 'Backup destination has been added.';
        $this->backupDestinationService->save($data, $this->destination, $user);

        $this->addFlash('success', $translator->trans($message));

        return $this->redirectToRoute('backup-destinations.index');
    }

    /**
     * @return FormInterface<BackupDestinationData>
     */
    protected function instantiateForm(): FormInterface
    {
        $data = $this->destination instanceof \App\Entity\BackupDestination ? BackupDestinationData::fromEntity($this->destination) : new BackupDestinationData();

        return $this->createForm(BackupDestinationType::class, $data);
    }
}
