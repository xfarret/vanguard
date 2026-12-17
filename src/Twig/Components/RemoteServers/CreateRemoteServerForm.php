<?php

declare(strict_types=1);

namespace App\Twig\Components\RemoteServers;

use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Model\ServerSettings;
use App\Entity\RemoteServer;
use App\Entity\User;
use App\Form\RemoteServerData;
use App\Form\RemoteServerType;
use App\Twig\Components\Toasts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
        private readonly ConnectionChecker $checker,
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%.pub')]
        private readonly string $publicKeyPath,
    ) {
    }

    /**
     * Commande à lancer sur le serveur pour autoriser la clé de Vanguard.
     */
    public function getOurPublicKey(): ?string
    {
        $key = is_file($this->publicKeyPath) ? file_get_contents($this->publicKeyPath) : false;

        return false === $key ? null : \sprintf("mkdir -p ~/.ssh && echo '%s' >> ~/.ssh/authorized_keys", trim($key));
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
    public function submit(EntityManagerInterface $entityManager, ClockInterface $clock, TranslatorInterface $translator): void
    {
        $this->submitForm();
        $data = $this->getForm()->getData();
        $user = $this->getUser();
        if (!$data instanceof RemoteServerData || !$user instanceof User) {
            throw new \LogicException('Le formulaire rend les données du serveur et la page demande un utilisateur connecté.');
        }

        $this->showingConnectionView = true;
        $this->canConnectToRemoteServer = $this->connectionAttempt($data);
        if (!$this->canConnectToRemoteServer) {
            return;
        }

        $server = $data->applyTo((new RemoteServer())->setUser($user))
            ->setConnectivityStatus(RemoteServer::STATUS_ONLINE)
            ->setLastConnectedAt($clock->now());
        $entityManager->persist($server);
        $entityManager->flush();

        $this->toast('success', $translator->trans('Remote server has been added.'));
    }

    /**
     * Sans utilisateur ni port SSH, la connexion n'est pas testée, comme dans Laravel.
     */
    private function connectionAttempt(RemoteServerData $data): bool
    {
        if (null === $data->port || null === $data->username || '' === $data->username) {
            return true;
        }

        try {
            $this->checker->checkServer(new ServerSettings($data->ipAddress, $data->port, $data->username));

            return true;
        } catch (BackupException $exception) {
            $this->connectionError = $exception->getMessage();

            return false;
        }
    }

    /**
     * @return FormInterface<RemoteServerData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(RemoteServerType::class, new RemoteServerData());
    }
}
