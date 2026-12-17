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

    private static function service(string $uri = 'https://vanguard.test', bool $yearInReview = false, string $now = 'now'): VanguardService
    {
        return new VanguardService('/nonexistent/key', '', $uri, '', $yearInReview, new MockClock($now));
    }
}
