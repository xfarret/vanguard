<?php

declare(strict_types=1);

namespace App\Command;

use App\Mail\EmailFactory;
use App\Repository\PersonalAccessTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:tokens-expiring-soon', description: 'Queue notifications for personal access tokens expiring soon')]
#[AsCronTask('0 9 * * *')]
final readonly class TokensExpiringSoonCommand
{
    public function __construct(
        private PersonalAccessTokenRepository $tokens,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $tokens = $this->tokens->findNeedingNotification();
        if ([] === $tokens) {
            $io->info('No tokens requiring notifications.');

            return 0;
        }

        foreach ($tokens as $token) {
            $user = $this->tokens->owner($token);
            if (!$user instanceof \App\Entity\User || '' === $user->getEmail()) {
                continue;
            }
            $this->mailer->send(EmailFactory::tokenExpiringSoon($user, $token, $this->clock->now()));
            $token->setLastNotificationSentAt($this->clock->now());
            $this->entityManager->flush();
        }
        $io->info(\sprintf('Notifications queued for %d expiring tokens.', \count($tokens)));

        return 0;
    }
}
