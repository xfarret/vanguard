<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * Données du gabarit commun : liens de navigation, bandeau des clés SSH, version.
 */
final class LayoutExtension
{
    /**
     * @var array<int, array{backup_tasks: bool, backup_destinations: bool, remote_servers: bool}>
     */
    private array $resources = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%')]
        private readonly string $privateKeyPath,
        #[Autowire(env: 'SSH_PASSPHRASE')]
        private readonly string $passphrase,
        #[Autowire('%kernel.project_dir%/VERSION')]
        private readonly string $versionFile,
        #[Autowire(env: 'bool:YEAR_IN_REVIEW')]
        private readonly bool $yearInReviewEnabled,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * L'utilisateur a-t-il des tâches, des destinations, des serveurs ? La navigation
     * n'affiche que les sections qui ont du contenu, comme dans Laravel.
     *
     * @return array{backup_tasks: bool, backup_destinations: bool, remote_servers: bool}
     */
    #[AsTwigFunction('user_resources')]
    public function userResources(User $user): array
    {
        return $this->resources[(int) $user->getId()] ??= [
            'backup_tasks' => $this->exists(BackupTask::class, $user),
            'backup_destinations' => $this->exists(BackupDestination::class, $user),
            'remote_servers' => $this->exists(RemoteServer::class, $user),
        ];
    }

    #[AsTwigFunction('ssh_keys_exist')]
    public function sshKeysExist(): bool
    {
        return is_file($this->privateKeyPath) && is_file($this->privateKeyPath.'.pub');
    }

    #[AsTwigFunction('ssh_passphrase_set')]
    public function sshPassphraseSet(): bool
    {
        return '' !== $this->passphrase;
    }

    #[AsTwigFunction('vanguard_version')]
    public function version(): string
    {
        return is_file($this->versionFile) ? trim((string) file_get_contents($this->versionFile)) : 'Unknown';
    }

    /**
     * Le bilan de l'année est ouvert du 1er décembre au 1er janvier suivant inclus
     * (year_in_review_active() de Laravel, qui calcule ces dates à partir de l'année en
     * cours : le 1er janvier n'y est donc jamais compris).
     */
    #[AsTwigFunction('year_in_review_active')]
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

    /**
     * @param class-string $class
     */
    private function exists(string $class, User $user): bool
    {
        return null !== $this->entityManager->getRepository($class)->findOneBy(['user' => $user]);
    }
}
