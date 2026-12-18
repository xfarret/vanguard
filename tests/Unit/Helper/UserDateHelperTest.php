<?php

declare(strict_types=1);

namespace App\Tests\Unit\Helper;

use App\Entity\User;
use App\Helper\UserDateHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * lastRunFormatted() et runTimeFormatted() de BackupTask dans Laravel.
 */
final class UserDateHelperTest extends TestCase
{
    public function testTheLastRunFollowsTheLanguageAndTheTimezoneOfTheUser(): void
    {
        $lastRun = new \DateTimeImmutable('2024-06-12 18:57:00 UTC');

        self::assertSame('12 June 2024 18:57', UserDateHelper::format($lastRun, $this->user('en', 'UTC'), 'd MMMM y HH:mm'));
        self::assertSame('12 juni 2024 18:57', UserDateHelper::format($lastRun, $this->user('da', 'UTC'), 'd MMMM y HH:mm'));
        self::assertSame('12 juni 2024 20:57', UserDateHelper::format($lastRun, $this->user('da', 'Europe/Copenhagen'), 'd MMMM y HH:mm'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function runTimes(): iterable
    {
        yield 'UTC' => ['04:45', 'UTC', '2024-06-12', '04:45'];
        yield 'Londres en été' => ['04:15', 'Europe/London', '2024-07-16', '05:15'];
        yield 'New York en hiver' => ['04:45', 'America/New_York', '2023-01-15', '23:45'];
        yield 'Los Angeles vers minuit' => ['23:45', 'America/Los_Angeles', '2023-07-15', '16:45'];
        yield 'Londres à midi' => ['12:00', 'Europe/London', '2023-07-15', '13:00'];
    }

    #[DataProvider('runTimes')]
    public function testTheRunTimeIsShownInTheTimezoneOfTheUserOnTheGivenDay(string $utcTime, string $timezone, string $day, string $expected): void
    {
        self::assertSame($expected, UserDateHelper::localTime($utcTime, $this->user('en', $timezone), new \DateTimeImmutable($day.' 00:00:00 UTC')));
    }

    public function testATaskWithoutRunTimeHasNoLocalTime(): void
    {
        self::assertNull(UserDateHelper::localTime(null, $this->user('en', 'UTC')));
    }

    private function user(string $language, string $timezone): User
    {
        return new User()->setLanguage($language)->setTimezone($timezone);
    }
}
