<?php

declare(strict_types=1);

namespace App\Command;

use App\Manager\UserManager;
use App\Mail\EmailFactory;
use App\Security\TwoFactor\TwoFactorAuthentications;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\MailerInterface;

#[AsCommand(name: 'vanguard:disable-two-factor', description: 'This command will disable two-factor authentication for a user.')]
final readonly class DisableTwoFactorCommand
{
    public function __construct(
        private UserManager $userManager,
        private TwoFactorAuthentications $twoFactorAuthentications,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    /**
     * Code de sortie 1 en cas d'erreur : Laravel rendait toujours 0.
     */
    public function __invoke(SymfonyStyle $io, #[Argument('The email address of the user.')] string $email): int
    {
        $user = $this->userManager->findOneByEmail($email);
        if (!$user instanceof \App\Entity\User) {
            $io->error(\sprintf("A user cannot be found with the email address '%s'", $email));

            return 1;
        }
        if (!$this->twoFactorAuthentications->isEnabled($user)) {
            $io->error(\sprintf('%s has not enabled two-factor authentication.', $user->getName()));

            return 1;
        }

        $this->twoFactorAuthentications->disable($user);
        $this->mailer->send($this->emailFactory->twoFactorDisabledByAdmin($user));
        $io->success(\sprintf('Disabled two-factor authentication for %s.', $user->getName()));

        return 0;
    }
}
