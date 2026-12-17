<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\Entity\RemoteServer;
use App\Form\RemoteServerData;
use App\Form\RemoteServerType;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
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
 * Le mot de passe de la base n'est remplacé que s'il est saisi.
 */
#[AsLiveComponent]
final class UpdateRemoteServerForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public RemoteServer $server;

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->server);

        $this->submitForm();
        $data = $this->getForm()->getData();
        if (!$data instanceof RemoteServerData) {
            throw new \LogicException('Le formulaire rend les données du serveur.');
        }
        $data->applyTo($this->server);
        $entityManager->flush();

        $this->addFlash('success', $translator->trans('Remote server details saved.'));

        return $this->redirectToRoute('remote-servers.index');
    }

    /**
     * @return FormInterface<RemoteServerData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(RemoteServerType::class, RemoteServerData::fromEntity($this->server), ['tunnel_choice' => false]);
    }
}
