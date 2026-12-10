<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Times of day a backup task can be scheduled at.
 */
final class BackupTimes
{
    /**
     * Every quarter hour of the day, from "00:00" to "23:45".
     *
     * @return Collection<int, string>
     */
    public static function quarterHours(): Collection
    {
        return collect(range(0, 95))->map(fn (int $quarterHour): string => self::formatQuarterHour($quarterHour));
    }

    private static function formatQuarterHour(int $quarterHour): string
    {
        return sprintf('%02d:%02d', intdiv($quarterHour, 4), ($quarterHour % 4) * 15);
    }
}
