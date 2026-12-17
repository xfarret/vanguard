<?php

declare(strict_types=1);

namespace App\Twig\Components;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bouton du bandeau des clés SSH manquantes (Other/GenerateSSHKeysButton) : lance
 * vanguard:generate-ssh-key, pour un administrateur seulement.
 */
#[AsLiveComponent]
final class GenerateSshKeysButton
{
    use DefaultActionTrait;
    use Toasts;

    public function __construct(
        private readonly Security $security,
        private readonly KernelInterface $kernel,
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

        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $application->run(new ArrayInput(['command' => 'vanguard:generate-ssh-key']), new NullOutput());
        $this->logger->info('SSH key generation initiated via button.', ['user' => $user?->getUserIdentifier()]);
        $this->toast('success', $this->translator->trans('SSH key generation started. Please reload the page.'));
    }
}
