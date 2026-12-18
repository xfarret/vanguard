<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\User;
use App\Service\StatisticsService;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Appels à l'API des 30 derniers jours (getChartData() et getMethodBreakdownChartData() de
 * Unit/Models/ApiUsageTest).
 */
final class StatisticsServiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testDaysWithoutCallsCountZeroAndNoMethodIsListed(): void
    {
        self::mockTime('2024-07-30 12:00:00');

        $usage = self::getContainer()->get(StatisticsService::class)->apiUsage(UserFactory::createOne());

        self::assertCount(30, $usage['labels']);
        self::assertSame('2024-07-01', $usage['labels'][0]);
        self::assertSame('2024-07-30', $usage['labels'][29]);
        self::assertSame(array_fill(0, 30, 0), $usage['total']);
        self::assertSame([], $usage['methods']);
    }

    public function testCallsAreCountedPerDayAndPerMethod(): void
    {
        self::mockTime('2024-07-30 12:00:00');
        $user = UserFactory::createOne();
        $this->call($user, 'GET', '2024-07-29 10:00:00');
        $this->call($user, 'GET', '2024-07-29 11:00:00');
        $this->call($user, 'POST', '2024-07-29 12:00:00');
        $this->call($user, 'DELETE', '2024-07-30 09:00:00');

        $usage = self::getContainer()->get(StatisticsService::class)->apiUsage($user);

        self::assertSame(3, $usage['total'][28]);
        self::assertSame(1, $usage['total'][29]);
        self::assertSame(['DELETE', 'GET', 'POST'], array_column($usage['methods'], 'label'));
        self::assertSame([0, 1], \array_slice($usage['methods'][0]['data'], 28));
        self::assertSame([2, 0], \array_slice($usage['methods'][1]['data'], 28));
        self::assertSame([1, 0], \array_slice($usage['methods'][2]['data'], 28));
    }

    public function testTheLeapDayIsPartOfTheDays(): void
    {
        self::mockTime('2024-03-10 12:00:00');
        $user = UserFactory::createOne();
        $this->call($user, 'GET', '2024-02-29 12:00:00');

        $usage = self::getContainer()->get(StatisticsService::class)->apiUsage($user);
        $leapDay = array_search('2024-02-29', $usage['labels'], true);

        self::assertIsInt($leapDay);
        self::assertSame('2024-03-01', $usage['labels'][$leapDay + 1]);
        self::assertSame(1, $usage['total'][$leapDay]);
        self::assertSame(1, $usage['methods'][0]['data'][$leapDay]);
    }

    private function call(User $user, string $method, string $createdAt): void
    {
        self::getContainer()->get(Connection::class)->insert('api_usages', [
            'user_id' => $user->getId(),
            'endpoint' => '/api/user',
            'method' => $method,
            'response_status' => 200,
            'response_time_ms' => 10,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
