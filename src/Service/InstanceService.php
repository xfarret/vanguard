<?php

declare(strict_types=1);

namespace App\Service;

use App\Manager\BackupTaskManager;
use App\Manager\DatabaseManager;
use App\Manager\UserManager;
use App\Security\AdminVoter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Exception\InvalidArgumentException;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Process\Process;

/**
 * Détails de l'instance pour les administrateurs (InstanceDetailsController).
 */
readonly class InstanceService
{
    public function __construct(
        private UserManager $userManager,
        private BackupTaskManager $backupTaskManager,
        private DatabaseManager $databaseManager,
        private VanguardService $vanguardService,
        private AdminVoter $adminVoter,
        #[Autowire(env: 'MAILER_DSN')]
        private string $mailerDsn,
    ) {
    }

    /**
     * @return array{php_version: string, symfony_version: string, server_info: string, domain: string, workers_running: bool, admin_count: int, user_count: int, backup_task_count: int, database: array{type: string, version: string}, vanguard_version: string, smtp: array{host: string|null, port: int|null, scheme: string|null}}
     */
    public function details(string $domain, ?string $serverSoftware): array
    {
        return [
            'php_version' => \PHP_VERSION,
            'symfony_version' => Kernel::VERSION,
            'server_info' => $serverSoftware ?? 'Unknown',
            'domain' => $domain,
            'workers_running' => $this->workersRunning(),
            'admin_count' => \count($this->adminVoter->adminEmails()),
            'user_count' => $this->userManager->countAll(),
            'backup_task_count' => $this->backupTaskManager->countAll(),
            'database' => $this->databaseManager->serverInfo(),
            'vanguard_version' => $this->vanguardService->getVersion(),
            'smtp' => $this->smtp(),
        ];
    }

    /**
     * Un worker Messenger tourne sur la machine (Laravel cherchait « artisan horizon »).
     */
    private function workersRunning(): bool
    {
        $process = Process::fromShellCommandline('ps aux | grep "messenger:consume" | grep -v grep');
        $process->run();

        return $process->isSuccessful() && '' !== trim($process->getOutput());
    }

    /**
     * Hôte, port et schéma du transport, sans l'utilisateur ni le mot de passe.
     *
     * @return array{host: string|null, port: int|null, scheme: string|null}
     */
    private function smtp(): array
    {
        try {
            $dsn = Dsn::fromString($this->mailerDsn);
        } catch (InvalidArgumentException) {
            return ['host' => null, 'port' => null, 'scheme' => null];
        }

        return ['host' => $dsn->getHost(), 'port' => $dsn->getPort(), 'scheme' => $dsn->getScheme()];
    }
}
