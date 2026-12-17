<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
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
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    #[AsEventListener]
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User || $event->getAuthenticatedToken() instanceof RememberMeToken) {
            return;
        }
        $user->setMostRecentLoginIp($event->getRequest()->getClientIp())
            ->setLastLoginAt($this->clock->now());
        $this->entityManager->flush();
    }
}
