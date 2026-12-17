<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\UserService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:reset-quiet-mode', description: 'Resets the quiet mode for users whose quiet mode has expired.')]
#[AsCronTask('0 0 * * *')]
final readonly class ResetQuietModeCommand
{
    public function __construct(
        private UserService $userService,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->info('Starting to reset expired quiet modes...');

        $users = $this->userService->endExpiredQuietModes();
        foreach ($users as $user) {
            $io->writeln(\sprintf('Quiet mode reset for user: %s', $user->getEmail()));
        }

        $io->info(\sprintf('Quiet mode reset for %d users.', \count($users)));

        return 0;
    }
}
