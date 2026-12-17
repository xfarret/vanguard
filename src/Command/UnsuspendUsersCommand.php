<?php

declare(strict_types=1);

namespace App\Command;

use App\Manager\UserSuspensionManager;
use App\Message\LiftSuspension;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:unsuspend-users', description: 'Checks if there are any users that need to be unsuspended.')]
#[AsCronTask('0 3 * * *')]
final readonly class UnsuspendUsersCommand
{
    public function __construct(
        private UserSuspensionManager $userSuspensionManager,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $suspensions = $this->userSuspensionManager->findEndingByToday();
        $io->info(\sprintf('Found %d suspensions to lift.', \count($suspensions)));
        if ([] === $suspensions) {
            return 0;
        }

        foreach ($suspensions as $suspension) {
            $this->bus->dispatch(new LiftSuspension((int) $suspension->getId()));
        }
        $io->info('Dispatched jobs to lift suspensions.');

        return 0;
    }
}
