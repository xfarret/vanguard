<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Service\UserService;
use App\Service\VanguardService;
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
        private readonly VanguardService $vanguardService,
        private readonly UserService $userService,
    ) {
    }

    /**
     * @return array{backup_tasks: bool, backup_destinations: bool, remote_servers: bool}
     */
    #[AsTwigFunction('user_resources')]
    public function userResources(User $user): array
    {
        return $this->resources[(int) $user->getId()] ??= $this->userService->userResources($user);
    }

    #[AsTwigFunction('ssh_keys_exist')]
    public function sshKeysExist(): bool
    {
        return $this->vanguardService->sshKeysExist();
    }

    #[AsTwigFunction('ssh_passphrase_set')]
    public function sshPassphraseSet(): bool
    {
        return '' !== $this->vanguardService->getSshPassphrase();
    }

    #[AsTwigFunction('vanguard_version')]
    public function version(): string
    {
        return $this->vanguardService->getVersion();
    }

    #[AsTwigFunction('year_in_review_active')]
    public function yearInReviewActive(): bool
    {
        return $this->vanguardService->yearInReviewActive();
    }
}
