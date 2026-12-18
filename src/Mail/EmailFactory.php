<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\BackupTaskLog;
use App\Entity\PersonalAccessToken;
use App\Entity\RemoteServer;
use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Mails de Laravel (app/Mail), mêmes sujets et mêmes textes. Le contexte ne contient que
 * des valeurs scalaires : il est sérialisé avec le mail quand Messenger le met en file.
 *
 * Un mail part dans la langue du destinataire, même si son interface reste en anglais,
 * et en anglais si sa langue n'est pas proposée. Le sujet est traduit ici, le corps au
 * rendu du template avec la locale du mail.
 */
final readonly class EmailFactory
{
    private const string DEFAULT_LOCALE = 'en';

    /**
     * @param array<string, string> $availableLanguages
     */
    public function __construct(
        private TranslatorInterface $translator,
        #[Autowire(param: 'app.available_languages')]
        private array $availableLanguages,
    ) {
    }

    public function backupTaskFailed(User $user, string $taskLabel, string $errorMessage): TemplatedEmail
    {
        return $this->toUser($user, 'Backup task failed')
            ->htmlTemplate('email/backup_task/failed.html.twig')
            ->context([
                'first_name' => $user->getFirstName(),
                'task_label' => $taskLabel,
                'error_message' => self::limit($errorMessage, 50),
            ]);
    }

    public function backupTaskOutput(BackupTaskLog $log, string $emailAddress): TemplatedEmail
    {
        $successful = $log->getSuccessfulAt() instanceof \DateTimeImmutable;
        // Le flux de notification n'a pas de langue : celle du propriétaire de la tâche.
        $locale = $this->localeOf($log->getBackupTask()->getUser());

        return new TemplatedEmail()
            ->to($emailAddress)
            ->locale($locale)
            ->subject($this->translator->trans($successful ? 'Backup task completed' : 'Backup task failed', locale: $locale))
            ->htmlTemplate('email/backup_task/output.html.twig')
            ->context([
                'task_label' => $log->getBackupTask()->getLabel(),
                'successful' => $successful,
            ]);
    }

    public function sshKeyRemoved(RemoteServer $server): TemplatedEmail
    {
        return $this->toUser($server->getUser(), 'Notice of SSH Key Removal')
            ->htmlTemplate('email/remote_server/key_removed.html.twig')
            ->context([
                'first_name' => $server->getUser()->getFirstName(),
                'server_label' => $server->getLabel(),
            ]);
    }

    public function sshKeyRemovalFailed(RemoteServer $server, string $errorMessage): TemplatedEmail
    {
        return $this->toUser($server->getUser(), 'Failed to Remove SSH Key')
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
    public function backupSummary(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end, array $data): TemplatedEmail
    {
        $locale = $this->localeOf($user);

        return $this->toUser($user, 'Your Backup Performance Recap for {start} - {end}', ['start' => self::date($start, $locale, 'MMMdd'), 'end' => self::date($end, $locale, 'yMMMdd')])
            ->htmlTemplate('email/user/backup_summary.html.twig')
            ->context($data + [
                'first_name' => $user->getFirstName(),
                'start' => $start->format('Y-m-d'),
                'end' => $end->format('Y-m-d'),
            ]);
    }

    public function welcome(User $user, string $appName): TemplatedEmail
    {
        return $this->forUser($user, 'Welcome to {app}!', 'account/welcome', ['app' => $appName]);
    }

    public function resetPassword(User $user, string $resetUrl, int $expiresMinutes): TemplatedEmail
    {
        return $this->toUser($user, 'Reset Password Notification')
            ->htmlTemplate('email/user/account/reset_password.html.twig')
            ->context([
                'reset_url' => $resetUrl,
                'expires_minutes' => $expiresMinutes,
            ]);
    }

    public function quietModeExpired(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'Welcome back! Your Quiet Mode period has ended', 'account/quiet_mode_expired');
    }

    public function deletionConfirmation(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'Confirmation of account deletion', 'account/deletion_confirmation');
    }

    public function deviceLogin(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'Security Alert: New Device Login Detected', 'account/device_login');
    }

    public function suspensionLifted(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'Your suspension has been lifted', 'account/suspension_lifted');
    }

    public function tokenExpiringSoon(User $user, PersonalAccessToken $token, \DateTimeImmutable $now): TemplatedEmail
    {
        $expiresAt = $token->getExpiresAt();
        $locale = $this->localeOf($user);

        return $this->forUser($user, "Action Required: Your API Token '{name}' is Expiring Soon", 'account/token_expiring_soon', ['name' => $token->getName()])
            ->context([
                'first_name' => $user->getFirstName(),
                'token_name' => $token->getName(),
                'created_at' => self::dateTime($token->getCreatedAt(), $locale) ?? $this->translator->trans('N/A', locale: $locale),
                'last_used_at' => self::dateTime($token->getLastUsedAt(), $locale) ?? $this->translator->trans('Never used', locale: $locale),
                'expires_at' => self::dateTime($expiresAt, $locale) ?? $this->translator->trans('N/A', locale: $locale),
                // Laravel affichait le nombre de jours avec ses décimales (Carbon 3).
                'days_until_expiration' => $expiresAt instanceof \DateTimeImmutable ? max(0, intdiv($expiresAt->getTimestamp() - $now->getTimestamp(), 86400)) : 0,
            ]);
    }

    public function twoFactorEnabled(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'You have enabled two-factor authentication', 'two_factor/enabled');
    }

    public function twoFactorDisabled(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'Your two factor authentication has been disabled', 'two_factor/disabled');
    }

    public function twoFactorDisabledByAdmin(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'An admin has disabled your two-factor authentication', 'two_factor/admin_disabled');
    }

    /**
     * Comme Laravel, « Remaining » compte tous les codes, utilisés compris.
     */
    public function backupCodeConsumed(User $user, int $totalCount, int $usedCount): TemplatedEmail
    {
        return $this->forUser($user, 'You have consumed a backup code', 'two_factor/backup_code_consumed')
            ->context(['first_name' => $user->getFirstName(), 'remaining_count' => $totalCount, 'used_count' => $usedCount]);
    }

    public function lowBackupCodes(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'You are running low on backup codes!', 'two_factor/low_backup_codes');
    }

    public function noBackupCodesRemaining(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'You have no more backup codes!', 'two_factor/no_backup_codes');
    }

    public function backupCodesRegenerated(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'You have regenerated your backup codes', 'two_factor/regenerated_backup_codes');
    }

    public function backupCodesViewed(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'You have just viewed your backup codes', 'two_factor/viewed_backup_codes');
    }

    public function longstandingBackupCodes(User $user): TemplatedEmail
    {
        return $this->forUser($user, 'Are your backup codes safe?', 'two_factor/longstanding_follow_up');
    }

    /**
     * @param array<string, string> $subjectParameters
     */
    private function forUser(User $user, string $subject, string $template, array $subjectParameters = []): TemplatedEmail
    {
        return $this->toUser($user, $subject, $subjectParameters)
            ->htmlTemplate('email/user/'.$template.'.html.twig')
            ->context(['first_name' => $user->getFirstName()]);
    }

    /**
     * @param array<string, string> $subjectParameters
     */
    private function toUser(User $user, string $subject, array $subjectParameters = []): TemplatedEmail
    {
        $locale = $this->localeOf($user);

        return new TemplatedEmail()
            ->to(new Address($user->getEmail(), $user->getName()))
            ->locale($locale)
            ->subject($this->translator->trans($subject, $subjectParameters, locale: $locale));
    }

    private function localeOf(User $user): string
    {
        return isset($this->availableLanguages[$user->getLanguage()]) ? $user->getLanguage() : self::DEFAULT_LOCALE;
    }

    /**
     * Date courte dans la langue du mail : « Dec 07, 2026 » en anglais, comme Laravel,
     * « 07 déc. 2026 » en français.
     */
    private static function date(\DateTimeInterface $date, string $locale, string $skeleton): string
    {
        $pattern = new \IntlDatePatternGenerator($locale)->getBestPattern($skeleton);

        return self::intl(new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), \IntlDateFormatter::GREGORIAN, false === $pattern ? null : $pattern), $date);
    }

    /**
     * Date et heure dans la langue du mail : « December 5, 2026 at 3:00 PM » en anglais,
     * comme Laravel, « 5 décembre 2026 à 15:00 » en français.
     */
    private static function dateTime(?\DateTimeInterface $date, string $locale): ?string
    {
        return $date instanceof \DateTimeInterface ? self::intl(new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::SHORT, $date->getTimezone()), $date) : null;
    }

    /**
     * Depuis la version 72, l'ICU place une espace fine insécable (U+202F) avant AM et PM.
     * Une espace ordinaire garde le texte de Laravel.
     */
    private static function intl(\IntlDateFormatter $formatter, \DateTimeInterface $date): string
    {
        $formatted = $formatter->format($date);
        if (false === $formatted) {
            throw new \RuntimeException($formatter->getErrorMessage());
        }

        return str_replace("\u{202F}", ' ', $formatted);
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
