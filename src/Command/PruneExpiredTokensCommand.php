<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\PersonalAccessTokenRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Remplace sanctum:prune-expired. La configuration sanctum.expiration de Vanguard valait
 * null : seuls les jetons avec une date d'expiration sont supprimés.
 */
#[AsCommand(name: 'vanguard:prune-expired-tokens', description: 'Prune tokens expired for more than specified number of hours')]
#[AsCronTask('0 5 * * *')]
final readonly class PruneExpiredTokensCommand
{
    public function __construct(
        private PersonalAccessTokenRepository $tokens,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('The number of hours to retain expired Sanctum tokens')] int $hours = 24): int
    {
        $count = $this->tokens->deleteExpiredBefore($hours);
        $io->info(\sprintf('Tokens expired for more than [%d hours] pruned successfully.', $hours));
        if ($count > 0) {
            $io->writeln(\sprintf('%d tokens deleted.', $count));
        }

        return 0;
    }
}
