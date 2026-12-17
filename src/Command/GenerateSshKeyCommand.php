<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\VanguardService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'vanguard:generate-ssh-key', description: 'Crée la clé SSH de Vanguard')]
final readonly class GenerateSshKeyCommand
{
    public function __construct(
        private VanguardService $vanguardService,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $error = $this->vanguardService->generateSshKeys();
        if (null !== $error) {
            $io->error($error);

            return Command::FAILURE;
        }
        $io->success('SSH keys generated successfully.');

        return Command::SUCCESS;
    }
}
