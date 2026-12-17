<?php

declare(strict_types=1);

namespace App\Security;

use App\Service\UserService;
use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Date et adresse IP de la dernière connexion (LoginForm de Laravel). Une reconnexion par
 * « Se souvenir de moi » ne les change pas, comme dans Laravel.
 */
final readonly class LoginListener
{
    public function __construct(
        private UserService $userService,
    ) {
    }

    #[AsEventListener]
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User || $event->getAuthenticatedToken() instanceof RememberMeToken) {
            return;
        }
        $this->userService->recordLogin($user, $event->getRequest()->getClientIp());
    }
}
