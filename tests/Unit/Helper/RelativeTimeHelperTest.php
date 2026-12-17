<?php

declare(strict_types=1);

namespace App\Tests\Unit\Helper;

use App\Helper\RelativeTimeHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RelativeTimeHelperTest extends TestCase
{
    /**
     * @return iterable<array{string, string}>
     */
    public static function dates(): iterable
    {
        yield ['2024-03-15 09:59:59', '1 second ago'];
        yield ['2024-03-15 08:00:00', '2 hours ago'];
        yield ['2024-03-10 10:00:00', '5 days ago'];
        yield ['2024-02-15 10:00:00', '4 weeks ago'];
        yield ['2022-03-15 10:00:00', '2 years ago'];
        yield ['2024-03-15 10:01:00', '1 minute from now'];
    }

    #[DataProvider('dates')]
    public function testItDescribesTheTimeElapsed(string $date, string $expected): void
    {
        self::assertSame($expected, RelativeTimeHelper::diffForHumans(new \DateTimeImmutable($date), new \DateTimeImmutable('2024-03-15 10:00:00')));
    }
}
