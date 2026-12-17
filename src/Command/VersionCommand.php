<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(name: 'vanguard:version', description: 'Check the current version of Vanguard.')]
final readonly class VersionCommand
{
    private const string LATEST_RELEASE_URL = 'https://api.github.com/repos/vanguardsh/vanguard/releases/latest';

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%kernel.project_dir%/VERSION')]
        private string $versionFile,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option] bool $check = false): int
    {
        $current = $this->currentVersion();
        if (!$check) {
            $io->info(\sprintf('The current version of Vanguard is: %s.', $current));

            return 0;
        }

        try {
            /** @var array{tag_name?: string, published_at?: string} $release */
            $release = $this->httpClient->request('GET', self::LATEST_RELEASE_URL, ['headers' => ['User-Agent' => 'Vanguard']])->toArray();
        } catch (ExceptionInterface) {
            $io->error('Unable to check the latest version of Vanguard. Please try again later.');

            return 1;
        }

        $latest = $release['tag_name'] ?? null;
        if ($current === $latest) {
            $io->info('You are using the latest version of Vanguard.');

            return 0;
        }
        $io->warning('There is a new version of Vanguard available.');
        $io->info(\sprintf('You are using version %s and the latest version is %s (released on %s).', $current, $latest, $release['published_at'] ?? ''));

        return 0;
    }

    private function currentVersion(): string
    {
        $version = is_file($this->versionFile) ? file_get_contents($this->versionFile) : false;

        return false === $version ? 'Unknown' : trim($version);
    }
}
