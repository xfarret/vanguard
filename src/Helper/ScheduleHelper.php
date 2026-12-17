<?php

declare(strict_types=1);

namespace App\Helper;

/**
 * Passage de l'heure (et du jour des tâches hebdomadaires) entre le fuseau de
 * l'utilisateur et l'UTC du planning. Comme Carbon::createFromFormat('H:i') dans
 * Laravel, le décalage est celui de la semaine en cours. Un décalage peut changer le jour :
 * lundi 00:30 à Paris est dimanche 23:30 en UTC.
 */
final readonly class ScheduleHelper
{
    /**
     * @return array{time: string, weekday: int|null}
     */
    public static function toUtc(string $time, ?int $weekday, string $timezone, \DateTimeImmutable $now): array
    {
        return self::convert($time, $weekday, new \DateTimeZone($timezone), new \DateTimeZone('UTC'), $now);
    }

    /**
     * @return array{time: string, weekday: int|null}
     */
    public static function fromUtc(string $time, ?int $weekday, string $timezone, \DateTimeImmutable $now): array
    {
        return self::convert($time, $weekday, new \DateTimeZone('UTC'), new \DateTimeZone($timezone), $now);
    }

    /**
     * @return array{time: string, weekday: int|null}
     */
    private static function convert(string $time, ?int $weekday, \DateTimeZone $from, \DateTimeZone $to, \DateTimeImmutable $now): array
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time, 2));
        $date = $now->setTimezone($from)->setTime($hour, $minute);
        if (null !== $weekday) {
            $date = $date->modify(\sprintf('%+d days', $weekday - (int) $date->format('w')));
        }
        $date = $date->setTimezone($to);

        return ['time' => $date->format('H:i'), 'weekday' => null === $weekday ? null : (int) $date->format('w')];
    }
}
