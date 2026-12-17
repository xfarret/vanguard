<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Service\UserService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Sessions du profil (session-manager de Laravel). Les sessions de Symfony ne sont pas
 * en base : la page ne les liste pas et permet seulement de déconnecter les autres.
 */
#[AsLiveComponent]
final class SessionManager extends AbstractController
{
    use DefaultActionTrait;
    use Toasts;

    /**
     * Une propriété Live nommée « password » ne reçoit pas sa valeur dans les tests, d'où
     * ce nom.
     */
    #[LiveProp(writable: true)]
    public string $confirmationPassword = '';

    #[LiveProp]
    public ?string $error = null;

    public function __construct(
        private readonly UserService $userService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveAction]
    public function logoutOtherBrowserSessions(): void
    {
        $password = $this->confirmationPassword;
        $this->confirmationPassword = '';
        $this->error = null;
        $user = $this->currentUser();
        if ('' === $password) {
            $this->error = $this->translator->trans('The password field is required.');

            return;
        }
        if (!$this->userService->isPasswordValid($user, $password)) {
            $this->error = $this->translator->trans('The password is incorrect.');

            return;
        }

        $this->userService->logoutOtherSessions($user, $password);
        $this->dispatchBrowserEvent('close-modal', ['name' => 'confirm-logout-other-browser-sessions']);
        $this->toast('success', $this->translator->trans('All other browser sessions have been successfully terminated.'));
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page des sessions demande un utilisateur connecté.');
        }

        return $user;
    }
}
