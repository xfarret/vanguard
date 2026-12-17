<?php

declare(strict_types=1);

namespace App\Command;

use App\Mail\EmailFactory;
use App\Repository\BackupTaskLogRepository;
use App\Repository\UserRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Récapitulatif hebdomadaire des sauvegardes, du lundi au vendredi de la semaine passée,
 * aux utilisateurs qui l'ont demandé. Le lundi à 7 h, comme dans Laravel.
 */
#[AsCommand(name: 'vanguard:dispatch-summary-emails', description: 'Sends dispatch summary emails to all opted-in users.')]
#[AsCronTask('0 7 * * 1')]
final readonly class SendSummaryEmailsCommand
{
    public function __construct(
        private UserRepository $users,
        private BackupTaskLogRepository $logs,
        private MailerInterface $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->info('Beginning to gather data to send summary emails.');

        $users = $this->users->findOptedInToReceiveSummaryEmails();
        if ([] === $users) {
            $io->info('No users opted in to receive summary emails.');

            return 0;
        }

        $start = $this->clock->now()->modify('monday last week')->setTime(0, 0);
        $end = $start->modify('+4 days')->setTime(23, 59, 59, 999999);
        $sent = 0;
        foreach ($users as $user) {
            $counts = $this->logs->countForUserBetween($user, $start, $end);
            if (0 === $counts['total']) {
                continue;
            }
            $this->mailer->send(EmailFactory::backupSummary($user, $start, $end, [
                'total_tasks' => $counts['total'],
                'successful_tasks' => $counts['successful'],
                'failed_tasks' => $counts['total'] - $counts['successful'],
                'success_rate' => $counts['successful'] / $counts['total'] * 100,
            ]));
            ++$sent;
        }

        $io->info(\sprintf('Sent summary emails to %d opted-in users.', $sent));

        return 0;
    }
}
