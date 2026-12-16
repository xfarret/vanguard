<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Crée la clé SSH avec laquelle Vanguard se connecte aux serveurs et aux destinations SFTP.
 * Même clé que la commande Laravel : RSA 4096 bits, protégée par SSH_PASSPHRASE.
 */
#[AsCommand(name: 'vanguard:generate-ssh-key', description: 'Crée la clé SSH de Vanguard')]
final readonly class GenerateSshKeyCommand
{
    public function __construct(
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%')]
        private string $privateKeyPath,
        #[Autowire(env: 'SSH_PASSPHRASE')]
        #[\SensitiveParameter]
        private string $passphrase,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $defaultUri,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if (file_exists($this->privateKeyPath) || file_exists($this->privateKeyPath.'.pub')) {
            $io->error('SSH keys already exist. Cannot generate new keys.');

            return Command::FAILURE;
        }
        if ('' === $this->passphrase) {
            $io->error('SSH Passphrase is missing. Please set the SSH_PASSPHRASE environment variable.');

            return Command::FAILURE;
        }
        $directory = \dirname($this->privateKeyPath);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Directory "%s" was not created', $directory));
        }

        $host = (string) (parse_url($this->defaultUri, \PHP_URL_HOST) ?? 'localhost');
        $process = new Process(['ssh-keygen', '-t', 'rsa', '-b', '4096', '-f', $this->privateKeyPath, '-N', $this->passphrase, '-C', 'worker@'.$host]);
        try {
            $process->mustRun();
        } catch (ProcessFailedException) {
            $io->error('Failed to generate SSH keys.');

            return Command::FAILURE;
        }
        $io->success('SSH keys generated successfully.');

        return Command::SUCCESS;
    }
}
