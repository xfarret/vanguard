<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\VanguardService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class VanguardServiceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function instances(): iterable
    {
        yield 'instance officielle' => ['https://app.vanguardbackup.com', true];
        yield 'barre finale' => ['https://app.vanguardbackup.com/', true];
        yield 'autre instance' => ['https://backups.example.com', false];
    }

    #[DataProvider('instances')]
    public function testTheOfficialInstanceIsRecognisedByItsUrl(string $uri, bool $official): void
    {
        self::assertSame($official, self::service($uri)->isOfficialInstance());
    }

    /**
     * @return iterable<string, array{bool, string, bool}>
     */
    public static function yearInReviewDates(): iterable
    {
        yield 'en décembre' => [true, '2024-12-15 10:00:00', true];
        yield 'fonction désactivée' => [false, '2024-12-15 10:00:00', false];
        yield 'avant le 1er décembre' => [true, '2024-11-30 10:00:00', false];
        yield 'après le 1er janvier' => [true, '2025-01-02 10:00:00', false];
    }

    #[DataProvider('yearInReviewDates')]
    public function testTheYearInReviewIsActiveInDecemberWhenEnabled(bool $enabled, string $now, bool $active): void
    {
        self::assertSame($active, self::service(yearInReview: $enabled, now: $now)->yearInReviewActive());
    }

    private static function service(string $uri = 'https://vanguard.test', bool $yearInReview = false, string $now = 'now'): VanguardService
    {
        return new VanguardService('/nonexistent/key', '', $uri, '', $yearInReview, new MockClock($now));
    }
}
