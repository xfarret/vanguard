<?php

declare(strict_types=1);

namespace App\Api\Resource;

use App\Entity\User;

/**
 * Dates affichées dans la langue et le fuseau de l'utilisateur, comme les isoFormat() de
 * Carbon dans Laravel (mêmes noms de mois et de jours, venus du CLDR).
 */
final class UserDates
{
    public static function format(\DateTimeInterface $date, User $user, string $pattern): string
    {
        $formatter = new \IntlDateFormatter($user->getLanguage(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $user->getTimezone(), \IntlDateFormatter::GREGORIAN, $pattern);

        return (string) $formatter->format($date);
    }

    /**
     * Heure HH:MM en UTC (time_to_run_at), dans le fuseau de l'utilisateur : runTimeFormatted().
     */
    public static function localTime(?string $utcTime, User $user): ?string
    {
        if (null === $utcTime || 1 !== preg_match('/^\d{1,2}:\d{2}$/', $utcTime)) {
            return null;
        }

        return new \DateTimeImmutable($utcTime, new \DateTimeZone('UTC'))->setTimezone(new \DateTimeZone($user->getTimezone()))->format('H:i');
    }
}
