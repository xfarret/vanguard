<?php

declare(strict_types=1);

namespace App\Command;

use App\Mail\EmailFactory;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:notify-old-backup-codes', description: 'Notify users with outdated two-factor backup codes via email.')]
#[AsCronTask('0 0 1 * *')]
final readonly class NotifyOldBackupCodesCommand
{
    public function __construct(
        private UserRepository $users,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): int
    {
        $users = $this->users->findWithOutdatedBackupCodes();
        foreach ($users as $user) {
            $this->mailer->send(EmailFactory::longstandingBackupCodes($user));
        }
        if ([] !== $users) {
            $this->logger->info(\sprintf('Sent %d users emails about their outdated backup codes.', \count($users)));
        }

        return 0;
    }
}
