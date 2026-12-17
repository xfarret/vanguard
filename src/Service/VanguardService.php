<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

readonly class VanguardService
{
    public function __construct(
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%')]
        private string $privateKeyPath,
        #[Autowire(env: 'SSH_PASSPHRASE')]
        #[\SensitiveParameter]
        private string $passphrase,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $defaultUri,
        #[Autowire('%kernel.project_dir%/VERSION')]
        private string $versionFile,
        #[Autowire(env: 'bool:YEAR_IN_REVIEW')]
        private bool $yearInReviewEnabled,
        private ClockInterface $clock,
    ) {
    }

    public function sshKeysExist(): bool
    {
        return is_file($this->privateKeyPath) && is_file($this->privateKeyPath.'.pub');
    }

    public function getSshPassphrase(): string
    {
        return $this->passphrase;
    }

    public function getPublicKey(): ?string
    {
        $publicKeyPath = $this->privateKeyPath.'.pub';
        $key = is_file($publicKeyPath) ? file_get_contents($publicKeyPath) : false;

        return false === $key ? null : $key;
    }

    /**
     * Commande à lancer sur un serveur pour y autoriser la clé de Vanguard.
     */
    public function getAuthorizeKeyCommand(): ?string
    {
        $key = $this->getPublicKey();

        return null === $key ? null : \sprintf("mkdir -p ~/.ssh && echo '%s' >> ~/.ssh/authorized_keys", trim($key));
    }

    /**
     * Crée la clé SSH avec laquelle Vanguard se connecte aux serveurs et aux destinations
     * SFTP. Même clé que la commande Laravel : RSA 4096 bits, protégée par SSH_PASSPHRASE.
     *
     * @return string|null message d'erreur, ou null quand la clé est créée
     */
    public function generateSshKeys(): ?string
    {
        if (file_exists($this->privateKeyPath) || file_exists($this->privateKeyPath.'.pub')) {
            return 'SSH keys already exist. Cannot generate new keys.';
        }
        if ('' === $this->passphrase) {
            return 'SSH Passphrase is missing. Please set the SSH_PASSPHRASE environment variable.';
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
            return 'Failed to generate SSH keys.';
        }

        return null;
    }

    public function getVersion(): string
    {
        return is_file($this->versionFile) ? trim((string) file_get_contents($this->versionFile)) : 'Unknown';
    }

    /**
     * Le bilan de l'année est ouvert du 1er décembre au 1er janvier suivant inclus
     * (year_in_review_active() de Laravel, qui calcule ces dates à partir de l'année en
     * cours : le 1er janvier n'y est donc jamais compris).
     */
    /**
     * Instance officielle de Vanguard (config('app.url') === 'https://app.vanguardbackup.com'
     * dans help-page.blade.php).
     */
    public function isOfficialInstance(): bool
    {
        return 'https://app.vanguardbackup.com' === rtrim($this->defaultUri, '/');
    }

    public function yearInReviewActive(): bool
    {
        if (!$this->yearInReviewEnabled) {
            return false;
        }

        $now = $this->clock->now();
        $year = (int) $now->format('Y');

        return $now >= $now->setDate($year, 12, 1)->setTime(0, 0)
            && $now <= $now->setDate($year + 1, 1, 1)->setTime(23, 59, 59);
    }
}
