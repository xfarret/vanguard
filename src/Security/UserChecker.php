<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserSuspensionRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse un compte suspendu (CheckAccountState de Laravel). Le firewall appelle aussi ce
 * contrôle à chaque requête : une requête par page.
 */
final readonly class UserChecker implements UserCheckerInterface
{
    public function __construct(
        private UserSuspensionRepository $suspensions,
    ) {
    }

    public function checkPreAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && $this->suspensions->hasSuspendedAccount($user)) {
            throw new CustomUserMessageAccountStatusException('Your account has been suspended.');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
