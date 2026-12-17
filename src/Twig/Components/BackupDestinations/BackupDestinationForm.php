<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupDestinations;

use App\Entity\BackupDestination;
use App\Entity\User;
use App\Form\BackupDestinationData;
use App\Form\BackupDestinationType;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%.pub')]
        private readonly string $publicKeyPath,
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
        $key = is_file($this->publicKeyPath) ? file_get_contents($this->publicKeyPath) : false;

        return false === $key ? null : \sprintf("mkdir -p ~/.ssh && echo '%s' >> ~/.ssh/authorized_keys", trim($key));
    }

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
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

        if (!$this->destination instanceof \App\Entity\BackupDestination) {
            $entityManager->persist($data->applyTo((new BackupDestination())->setUser($user)));
            $message = 'Backup destination has been added.';
        } else {
            $data->applyTo($this->destination);
            $message = 'Backup destination has been updated.';
        }
        $entityManager->flush();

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
