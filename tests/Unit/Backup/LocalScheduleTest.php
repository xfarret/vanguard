<?php

declare(strict_types=1);

namespace App\Tests\Unit\Backup;

use App\Backup\LocalSchedule;
use PHPUnit\Framework\TestCase;

final class LocalScheduleTest extends TestCase
{
    public function testTheTimeIsConvertedWithTheOffsetOfTheCurrentWeek(): void
    {
        $winter = new \DateTimeImmutable('2026-01-14 12:00', new \DateTimeZone('UTC'));
        $summer = new \DateTimeImmutable('2026-07-15 12:00', new \DateTimeZone('UTC'));

        self::assertSame(['time' => '08:00', 'weekday' => null], LocalSchedule::toUtc('09:00', null, 'Europe/Paris', $winter));
        self::assertSame(['time' => '07:00', 'weekday' => null], LocalSchedule::toUtc('09:00', null, 'Europe/Paris', $summer));
        self::assertSame(['time' => '09:00', 'weekday' => null], LocalSchedule::fromUtc('08:00', null, 'Europe/Paris', $winter));
    }

    public function testTheWeekdayFollowsTheTime(): void
    {
        $now = new \DateTimeImmutable('2026-01-14 12:00', new \DateTimeZone('UTC'));

        self::assertSame(['time' => '23:30', 'weekday' => 0], LocalSchedule::toUtc('00:30', 1, 'Europe/Paris', $now));
        self::assertSame(['time' => '00:30', 'weekday' => 1], LocalSchedule::fromUtc('23:30', 0, 'Europe/Paris', $now));
        self::assertSame(['time' => '04:00', 'weekday' => 0], LocalSchedule::toUtc('20:00', 6, 'America/Los_Angeles', $now));
        self::assertSame(['time' => '10:00', 'weekday' => 3], LocalSchedule::toUtc('10:00', 3, 'UTC', $now));
    }
}
