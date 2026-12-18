<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\BackupTaskLog;
use App\Entity\PersonalAccessToken;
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
        $successful = $log->getSuccessfulAt() instanceof \DateTimeImmutable;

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

    public static function welcome(User $user, string $appName): TemplatedEmail
    {
        return self::forUser($user, \sprintf('Welcome to %s!', $appName), 'account/welcome');
    }

    public static function quietModeExpired(User $user): TemplatedEmail
    {
        return self::forUser($user, 'Welcome back! Your Quiet Mode period has ended', 'account/quiet_mode_expired');
    }

    public static function deletionConfirmation(User $user): TemplatedEmail
    {
        return self::forUser($user, 'Confirmation of account deletion', 'account/deletion_confirmation');
    }

    public static function deviceLogin(User $user): TemplatedEmail
    {
        return self::forUser($user, 'Security Alert: New Device Login Detected', 'account/device_login');
    }

    public static function suspensionLifted(User $user): TemplatedEmail
    {
        return self::forUser($user, 'Your suspension has been lifted', 'account/suspension_lifted');
    }

    public static function tokenExpiringSoon(User $user, PersonalAccessToken $token, \DateTimeImmutable $now): TemplatedEmail
    {
        $expiresAt = $token->getExpiresAt();

        return self::forUser($user, \sprintf("Action Required: Your API Token '%s' is Expiring Soon", $token->getName()), 'account/token_expiring_soon')
            ->context([
                'first_name' => $user->getFirstName(),
                'token_name' => $token->getName(),
                'created_at' => self::tokenDate($token->getCreatedAt(), 'N/A'),
                'last_used_at' => self::tokenDate($token->getLastUsedAt(), 'Never used'),
                'expires_at' => self::tokenDate($expiresAt, 'N/A'),
                // Laravel affichait le nombre de jours avec ses décimales (Carbon 3).
                'days_until_expiration' => $expiresAt instanceof \DateTimeImmutable ? max(0, intdiv($expiresAt->getTimestamp() - $now->getTimestamp(), 86400)) : 0,
            ]);
    }

    public static function twoFactorEnabled(User $user): TemplatedEmail
    {
        return self::forUser($user, 'You have enabled two-factor authentication', 'two_factor/enabled');
    }

    public static function twoFactorDisabled(User $user): TemplatedEmail
    {
        return self::forUser($user, 'Your two factor authentication has been disabled', 'two_factor/disabled');
    }

    public static function twoFactorDisabledByAdmin(User $user): TemplatedEmail
    {
        return self::forUser($user, 'An admin has disabled your two-factor authentication', 'two_factor/admin_disabled');
    }

    /**
     * Comme Laravel, « Remaining » compte tous les codes, utilisés compris.
     */
    public static function backupCodeConsumed(User $user, int $totalCount, int $usedCount): TemplatedEmail
    {
        return self::forUser($user, 'You have consumed a backup code', 'two_factor/backup_code_consumed')
            ->context(['first_name' => $user->getFirstName(), 'remaining_count' => $totalCount, 'used_count' => $usedCount]);
    }

    public static function lowBackupCodes(User $user): TemplatedEmail
    {
        return self::forUser($user, 'You are running low on backup codes!', 'two_factor/low_backup_codes');
    }

    public static function noBackupCodesRemaining(User $user): TemplatedEmail
    {
        return self::forUser($user, 'You have no more backup codes!', 'two_factor/no_backup_codes');
    }

    public static function backupCodesRegenerated(User $user): TemplatedEmail
    {
        return self::forUser($user, 'You have regenerated your backup codes', 'two_factor/regenerated_backup_codes');
    }

    public static function backupCodesViewed(User $user): TemplatedEmail
    {
        return self::forUser($user, 'You have just viewed your backup codes', 'two_factor/viewed_backup_codes');
    }

    public static function longstandingBackupCodes(User $user): TemplatedEmail
    {
        return self::forUser($user, 'Are your backup codes safe?', 'two_factor/longstanding_follow_up');
    }

    private static function forUser(User $user, string $subject, string $template): TemplatedEmail
    {
        return self::toUser($user)
            ->subject($subject)
            ->htmlTemplate('email/user/'.$template.'.html.twig')
            ->context(['first_name' => $user->getFirstName()]);
    }

    private static function tokenDate(?\DateTimeImmutable $date, string $default): string
    {
        return $date?->format('F j, Y \\a\\t g:i A') ?? $default;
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
