<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\Entity\User;
use App\Form\RemoteServerData;
use App\Form\RemoteServerType;
use App\Service\RemoteServerService;
use App\Service\VanguardService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Ajout d'un serveur après un test de connexion SSH (Livewire CreateRemoteServerForm).
 */
#[AsLiveComponent]
final class CreateRemoteServerForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use Toasts;

    #[LiveProp]
    public bool $showingConnectionView = false;

    #[LiveProp]
    public bool $canConnectToRemoteServer = false;

    #[LiveProp]
    public string $connectionError = '';

    public function __construct(
        private readonly RemoteServerService $remoteServerService,
        private readonly VanguardService $vanguardService,
    ) {
    }

    /**
     * Commande à lancer sur le serveur pour autoriser la clé de Vanguard.
     */
    public function getOurPublicKey(): ?string
    {
        return $this->vanguardService->getAuthorizeKeyCommand();
    }

    #[LiveAction]
    public function usingServerProvider(#[LiveArg] string $provider, TranslatorInterface $translator): void
    {
        $this->formValues['useTunnelSsh'] = '1';
        $this->formValues['username'] = $provider;
        $this->formValues['port'] = '22';
        $this->toast('success', $translator->trans('The username has been updated to ":username".', [':username' => $provider]));
    }

    #[LiveAction]
    public function returnToForm(): void
    {
        $this->showingConnectionView = false;
    }

    #[LiveAction]
    public function submit(TranslatorInterface $translator): void
    {
        $this->submitForm();
        $data = $this->getForm()->getData();
        $user = $this->getUser();
        if (!$data instanceof RemoteServerData || !$user instanceof User) {
            throw new \LogicException('Le formulaire rend les données du serveur et la page demande un utilisateur connecté.');
        }

        $this->showingConnectionView = true;
        $error = $this->remoteServerService->testConnection($data);
        $this->canConnectToRemoteServer = null === $error;
        if (null !== $error) {
            $this->connectionError = $error;

            return;
        }

        $this->remoteServerService->create($data, $user);

        $this->toast('success', $translator->trans('Remote server has been added.'));
    }

    /**
     * @return FormInterface<RemoteServerData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(RemoteServerType::class, new RemoteServerData());
    }
}
