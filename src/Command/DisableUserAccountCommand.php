<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\UserSuspension;
use App\Repository\UserRepository;
use App\Repository\UserSuspensionRepository;
use App\Security\AdminVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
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
        private UserRepository $users,
        private UserSuspensionRepository $suspensions,
        private AdminVoter $adminVoter,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The ID of the user')] string $user): int
    {
        if (!is_numeric($user)) {
            $io->error('The value provided is not an id.');

            return 1;
        }
        $account = $this->users->find((int) $user);
        if (null === $account) {
            $io->error(\sprintf('User with ID %d not found.', (int) $user));

            return 1;
        }
        if ($this->adminVoter->isAdmin($account)) {
            $io->error('Cannot suspend an administrator account.');

            return 1;
        }
        if ($this->suspensions->hasSuspendedAccount($account)) {
            $io->info('User account is already suspended.');

            return 0;
        }

        $this->entityManager->persist(new UserSuspension()
            ->setUser($account)
            ->setSuspendedAt($this->clock->now())
            ->setSuspendedReason('Manual Suspension')
            ->setPrivateNote('This suspension was performed with an Artisan Command.'));
        $this->entityManager->flush();
        $io->success('User account has been suspended and all sessions cleared.');

        return 0;
    }
}
