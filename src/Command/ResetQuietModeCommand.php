<?php

declare(strict_types=1);

namespace App\Command;

use App\Mail\EmailFactory;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:reset-quiet-mode', description: 'Resets the quiet mode for users whose quiet mode has expired.')]
#[AsCronTask('0 0 * * *')]
final readonly class ResetQuietModeCommand
{
    public function __construct(
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->info('Starting to reset expired quiet modes...');

        $users = $this->users->findWithQuietModeEndingByToday();
        foreach ($users as $user) {
            $user->setQuietUntil(null);
            $this->entityManager->flush();
            $this->mailer->send(EmailFactory::quietModeExpired($user));
            $io->writeln(\sprintf('Quiet mode reset for user: %s', $user->getEmail()));
        }

        $io->info(\sprintf('Quiet mode reset for %d users.', \count($users)));

        return 0;
    }
}
