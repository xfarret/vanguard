<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Manager\NotificationStreamManager;
use App\Manager\BackupTaskLogManager;
use App\Message\SendBackupTaskNotification;
use App\Notification\NotificationStreamSender;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendBackupTaskNotificationHandler
{
    public function __construct(
        private BackupTaskLogManager $backupTaskLogManager,
        private NotificationStreamManager $notificationStreamManager,
        private NotificationStreamSender $sender,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SendBackupTaskNotification $message): void
    {
        $log = $this->backupTaskLogManager->find($message->backupTaskLogId);
        $stream = $this->notificationStreamManager->find($message->notificationStreamId);
        if (null === $log || null === $stream) {
            $this->logger->info('Backup task log or notification stream deleted, notification skipped.', ['log' => $message->backupTaskLogId, 'stream' => $message->notificationStreamId]);

            return;
        }

        $this->sender->send($stream, $log);
    }
}
