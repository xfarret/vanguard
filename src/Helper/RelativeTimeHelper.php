<?php

declare(strict_types=1);

namespace App\Helper;

/**
 * Durée écoulée lisible, comme diffForHumans() de Carbon : « 5 days ago ».
 */
final class RelativeTimeHelper
{
    private const array UNITS = [
        'year' => 31536000,
        'month' => 2592000,
        'week' => 604800,
        'day' => 86400,
        'hour' => 3600,
        'minute' => 60,
        'second' => 1,
    ];

    public static function diffForHumans(\DateTimeInterface $date, \DateTimeInterface $now): string
    {
        $seconds = $now->getTimestamp() - $date->getTimestamp();
        $suffix = $seconds >= 0 ? 'ago' : 'from now';
        $seconds = max(1, abs($seconds));
        foreach (self::UNITS as $unit => $length) {
            if ($seconds >= $length) {
                $count = intdiv($seconds, $length);

                return \sprintf('%d %s%s %s', $count, $unit, 1 === $count ? '' : 's', $suffix);
            }
        }

        return '1 second '.$suffix;
    }
}
