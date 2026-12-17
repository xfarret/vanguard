<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ApiTokenService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:tokens-expiring-soon', description: 'Queue notifications for personal access tokens expiring soon')]
#[AsCronTask('0 9 * * *')]
final readonly class TokensExpiringSoonCommand
{
    public function __construct(
        private ApiTokenService $apiTokenService,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = $this->apiTokenService->notifyExpiringTokens();
        if (0 === $count) {
            $io->info('No tokens requiring notifications.');

            return 0;
        }

        $io->info(\sprintf('Notifications queued for %d expiring tokens.', $count));

        return 0;
    }
}
