<?php

declare(strict_types=1);

namespace App\Notification;

use App\BackupEngine\Model\BackupResult;
use App\Entity\BackupTaskLog;
use App\Entity\NotificationStream;
use App\Mail\EmailFactory;
use App\Message\SendBackupTaskNotification;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Prévient l'utilisateur à la fin d'une sauvegarde, comme Laravel : mail d'échec au
 * propriétaire de la tâche (Backup::sendEmailNotificationOfTaskFailure()), puis un envoi
 * par flux de notification qui accepte ce résultat (BackupTask::sendNotifications()).
 * Les mails et les messages partent sur le transport async.
 */
final readonly class BackupTaskNotifier
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
        private MessageBusInterface $bus,
    ) {
    }

    public static function shouldNotify(NotificationStream $stream, bool $successful): bool
    {
        if ($stream->getUser()->hasQuietMode()) {
            return false;
        }

        return $successful ? $stream->hasSuccessfulBackupNotificationsEnabled() : $stream->hasFailedBackupNotificationsEnabled();
    }

    public function backupFinished(BackupTaskLog $log, BackupResult $result): void
    {
        $task = $log->getBackupTask();
        if (!$result->successful) {
            $this->mailer->send($this->emailFactory->backupTaskFailed($task->getUser(), $task->getLabel(), (string) $result->error?->getMessage()));
        }

        $successful = $log->getSuccessfulAt() instanceof \DateTimeImmutable;
        foreach ($task->getNotificationStreams() as $stream) {
            if (!self::shouldNotify($stream, $successful)) {
                continue;
            }
            if (NotificationStream::TYPE_EMAIL === $stream->getType()) {
                $this->mailer->send($this->emailFactory->backupTaskOutput($log, (string) $stream->getValue()));
                continue;
            }
            $this->bus->dispatch(new SendBackupTaskNotification((int) $log->getId(), (int) $stream->getId()));
        }
    }
}
