<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\UserService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

#[AsCommand(name: 'vanguard:notify-old-backup-codes', description: 'Notify users with outdated two-factor backup codes via email.')]
#[AsCronTask('0 0 1 * *')]
final readonly class NotifyOldBackupCodesCommand
{
    public function __construct(
        private UserService $userService,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): int
    {
        $count = $this->userService->sendOutdatedBackupCodesReminders();
        if ($count > 0) {
            $this->logger->info(\sprintf('Sent %d users emails about their outdated backup codes.', $count));
        }

        return 0;
    }
}
