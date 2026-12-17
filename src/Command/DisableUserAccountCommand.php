<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\UserSuspensionService;
use App\Manager\UserManager;
use App\Security\AdminVoter;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Suspension définitive. Les sessions ouvertes ne sont pas supprimées comme dans Laravel :
 * le firewall contrôle le compte à chaque requête et déconnecte l'utilisateur.
 */
#[AsCommand(name: 'vanguard:disable-user-account', description: 'Permanently suspend a user account.')]
final readonly class DisableUserAccountCommand
{
    public function __construct(
        private UserManager $userManager,
        private UserSuspensionService $userSuspensionService,
        private AdminVoter $adminVoter,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The ID of the user')] string $user): int
    {
        if (!is_numeric($user)) {
            $io->error('The value provided is not an id.');

            return 1;
        }
        $account = $this->userManager->find((int) $user);
        if (null === $account) {
            $io->error(\sprintf('User with ID %d not found.', (int) $user));

            return 1;
        }
        if ($this->adminVoter->isAdmin($account)) {
            $io->error('Cannot suspend an administrator account.');

            return 1;
        }
        if ($this->userSuspensionService->isSuspended($account)) {
            $io->info('User account is already suspended.');

            return 0;
        }

        $this->userSuspensionService->suspend($account, 'Manual Suspension', 'This suspension was performed with an Artisan Command.');
        $io->success('User account has been suspended and all sessions cleared.');

        return 0;
    }
}
