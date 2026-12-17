<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\UserService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Récapitulatif hebdomadaire des sauvegardes, du lundi au vendredi de la semaine passée,
 * aux utilisateurs qui l'ont demandé. Le lundi à 7 h, comme dans Laravel.
 */
#[AsCommand(name: 'vanguard:dispatch-summary-emails', description: 'Sends dispatch summary emails to all opted-in users.')]
#[AsCronTask('0 7 * * 1')]
final readonly class SendSummaryEmailsCommand
{
    public function __construct(
        private UserService $userService,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->info('Beginning to gather data to send summary emails.');

        $sent = $this->userService->sendWeeklySummaries();
        if (null === $sent) {
            $io->info('No users opted in to receive summary emails.');

            return 0;
        }

        $io->info(\sprintf('Sent summary emails to %d opted-in users.', $sent));

        return 0;
    }
}
