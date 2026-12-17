<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\BackupTaskLog;
use App\Entity\RemoteServer;
use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;

/**
 * Mails de Laravel (app/Mail), mêmes sujets et mêmes textes. Le contexte ne contient que
 * des valeurs scalaires : il est sérialisé avec le mail quand Messenger le met en file.
 */
final class EmailFactory
{
    public static function backupTaskFailed(User $user, string $taskLabel, string $errorMessage): TemplatedEmail
    {
        return self::toUser($user)
            ->subject('Backup task failed')
            ->htmlTemplate('email/backup_task/failed.html.twig')
            ->context([
                'first_name' => $user->getFirstName(),
                'task_label' => $taskLabel,
                'error_message' => self::limit($errorMessage, 50),
            ]);
    }

    public static function backupTaskOutput(BackupTaskLog $log, string $emailAddress): TemplatedEmail
    {
        $successful = null !== $log->getSuccessfulAt();

        return new TemplatedEmail()
            ->to($emailAddress)
            ->subject($successful ? 'Backup task completed' : 'Backup task failed')
            ->htmlTemplate('email/backup_task/output.html.twig')
            ->context([
                'task_label' => $log->getBackupTask()->getLabel(),
                'successful' => $successful,
            ]);
    }

    public static function sshKeyRemoved(RemoteServer $server): TemplatedEmail
    {
        return self::toUser($server->getUser())
            ->subject('Notice of SSH Key Removal')
            ->htmlTemplate('email/remote_server/key_removed.html.twig')
            ->context([
                'first_name' => $server->getUser()->getFirstName(),
                'server_label' => $server->getLabel(),
            ]);
    }

    public static function sshKeyRemovalFailed(RemoteServer $server, string $errorMessage): TemplatedEmail
    {
        return self::toUser($server->getUser())
            ->subject('Failed to Remove SSH Key')
            ->htmlTemplate('email/remote_server/key_removal_failed.html.twig')
            ->context([
                'first_name' => $server->getUser()->getFirstName(),
                'server_label' => $server->getLabel(),
                'error_message' => $errorMessage,
            ]);
    }

    /**
     * @param array{total_tasks: int, successful_tasks: int, failed_tasks: int, success_rate: float} $data
     */
    public static function backupSummary(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end, array $data): TemplatedEmail
    {
        return self::toUser($user)
            ->subject(\sprintf('Your Backup Performance Recap for %s - %s', $start->format('M d'), $end->format('M d, Y')))
            ->htmlTemplate('email/user/backup_summary.html.twig')
            ->context($data + [
                'first_name' => $user->getFirstName(),
                'start' => $start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
            ]);
    }

    private static function toUser(User $user): TemplatedEmail
    {
        return new TemplatedEmail()->to(new Address($user->getEmail(), $user->getName()));
    }

    /**
     * Str::limit() de Laravel : coupe à la largeur donnée et ajoute « ... ».
     */
    private static function limit(string $value, int $width): string
    {
        if (mb_strwidth($value, 'UTF-8') <= $width) {
            return $value;
        }

        return rtrim(mb_strimwidth($value, 0, $width, '', 'UTF-8')).'...';
    }
}
