<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\VanguardService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton du bandeau des clés SSH manquantes (Other/GenerateSSHKeysButton) : crée la
 * clé SSH de Vanguard, pour un administrateur seulement.
 */
#[AsLiveComponent]
final class GenerateSshKeysButton
{
    use DefaultActionTrait;
    use Toasts;

    public function __construct(
        private readonly Security $security,
        private readonly VanguardService $vanguardService,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveAction]
    public function generateKeys(): void
    {
        $user = $this->security->getUser();
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            $this->toast('error', $this->translator->trans('You do not have permission to perform this action.'));
            $this->logger->error('Non-admin user attempted to generate SSH keys.', ['user' => $user?->getUserIdentifier()]);

            return;
        }

        $this->vanguardService->generateSshKeys();
        $this->logger->info('SSH key generation initiated via button.', ['user' => $user?->getUserIdentifier()]);
        $this->toast('success', $this->translator->trans('SSH key generation started. Please reload the page.'));
    }
}
