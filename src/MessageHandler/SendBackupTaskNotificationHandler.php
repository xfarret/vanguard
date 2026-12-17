<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendBackupTaskNotification;
use App\Notification\NotificationStreamSender;
use App\Repository\BackupTaskLogRepository;
use App\Repository\NotificationStreamRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendBackupTaskNotificationHandler
{
    public function __construct(
        private BackupTaskLogRepository $logs,
        private NotificationStreamRepository $streams,
        private NotificationStreamSender $sender,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SendBackupTaskNotification $message): void
    {
        $log = $this->logs->find($message->backupTaskLogId);
        $stream = $this->streams->find($message->notificationStreamId);
        if (null === $log || null === $stream) {
            $this->logger->info('Backup task log or notification stream deleted, notification skipped.', ['log' => $message->backupTaskLogId, 'stream' => $message->notificationStreamId]);

            return;
        }

        $this->sender->send($stream, $log);
    }
}
