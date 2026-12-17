<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Envoie le résultat d'une sauvegarde sur un flux de notification (Discord, Slack, Teams,
 * Pushover, Telegram). Remplace les jobs Send*NotificationJob de Laravel.
 */
final readonly class SendBackupTaskNotification
{
    public function __construct(
        public int $backupTaskLogId,
        public int $notificationStreamId,
    ) {
    }
}
