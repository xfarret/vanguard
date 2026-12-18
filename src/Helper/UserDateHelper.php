<?php

declare(strict_types=1);

namespace App\Helper;

use App\Entity\User;

/**
 * Dates affichées dans la langue et le fuseau de l'utilisateur, comme les isoFormat() de
 * Carbon dans Laravel (mêmes noms de mois et de jours, venus du CLDR).
 */
final class UserDateHelper
{
    public static function format(\DateTimeInterface $date, User $user, string $pattern): string
    {
        $formatter = new \IntlDateFormatter($user->getInterfaceLanguage(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $user->getTimezone(), \IntlDateFormatter::GREGORIAN, $pattern);

        return (string) $formatter->format($date);
    }

    /**
     * Heure HH:MM en UTC (time_to_run_at), dans le fuseau de l'utilisateur : runTimeFormatted().
     * Le décalage est celui du jour donné, aujourd'hui par défaut, à cause de l'heure d'été.
     */
    public static function localTime(?string $utcTime, User $user, ?\DateTimeImmutable $day = null): ?string
    {
        if (null === $utcTime || 1 !== preg_match('/^\d{1,2}:\d{2}$/', $utcTime)) {
            return null;
        }
        $utc = new \DateTimeZone('UTC');
        [$hour, $minute] = array_map(intval(...), explode(':', $utcTime, 2));

        return ($day ?? new \DateTimeImmutable('now', $utc))->setTimezone($utc)->setTime($hour, $minute)->setTimezone(new \DateTimeZone($user->getTimezone()))->format('H:i');
    }

    /**
     * Jour de la semaine et quantième ordinal dans la langue de l'utilisateur, comme le
     * format « dddd Do » de Carbon : « Monday 15th », « lundi 15e ».
     */
    public static function weekdayWithOrdinal(\DateTimeInterface $date, User $user): string
    {
        $ordinal = new \NumberFormatter($user->getInterfaceLanguage(), \NumberFormatter::ORDINAL);
        $day = \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone($user->getTimezone()))->format('j');

        return self::format($date, $user, 'EEEE').' '.$ordinal->format((int) $day);
    }
}
