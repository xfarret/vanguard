<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\GreetingService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * Unit/Services/GreetingTest de Laravel.
 */
final class GreetingServiceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideGreetings(): iterable
    {
        yield 'matin' => ['2024-01-02 08:00:00', 'UTC', 'Good morning'];
        yield 'après-midi' => ['2024-01-02 14:00:00', 'UTC', 'Good afternoon'];
        yield 'soir' => ['2024-01-02 20:00:00', 'UTC', 'Good evening'];
        yield 'Berlin' => ['2024-01-02 08:00:00', 'Europe/Berlin', 'Good morning'];
        yield 'Shanghai' => ['2024-01-02 08:00:00', 'Asia/Shanghai', 'Good afternoon'];
        yield 'New York' => ['2024-01-02 08:00:00', 'America/New_York', 'Good morning'];
        yield 'Noël' => ['2026-12-25 00:00:00', 'UTC', 'Merry Christmas'];
        yield 'Nouvel an' => ['2026-01-01 00:00:00', 'UTC', 'Happy New Year'];
        yield 'Halloween' => ['2026-10-31 00:00:00', 'UTC', 'Happy Halloween'];
        yield 'Boxing Day' => ['2026-12-26 00:00:00', 'UTC', 'Happy Boxing Day'];
        yield '1er avril' => ['2026-04-01 00:00:00', 'UTC', "Happy April Fools' Day"];
    }

    #[DataProvider('provideGreetings')]
    public function testItGreetsByTimeOfDayOrHoliday(string $now, string $timezone, string $expected): void
    {
        $greeting = new GreetingService(new MockClock($now, 'UTC'), new IdentityTranslator());

        self::assertSame($expected, $greeting->greeting($timezone));
    }
}
