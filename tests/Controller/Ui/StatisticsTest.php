<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Page Statistiques (StatisticsPageTest).
 */
final class StatisticsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/statistics');

        self::assertResponseRedirects('/login');
    }

    public function testAUserWithoutTasksSeesThatNoDataIsAvailable(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/statistics');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No Data Available');
        self::assertSelectorNotExists('[data-controller="statistics-charts"]');
    }

    public function testThePageShowsTheStatisticsOfTheUserOnly(): void
    {
        self::mockTime('2024-03-15 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();
        $files = BackupTaskFactory::createOne(['user' => $user]);
        $database = BackupTaskFactory::createOne(['user' => $user, 'type' => BackupTask::TYPE_DATABASE]);
        BackupTaskFactory::createOne(['user' => $user, 'pausedAt' => new \DateTimeImmutable('2024-03-01')]);
        $other = BackupTaskFactory::createOne();
        RemoteServerFactory::createOne(['user' => $user]);
        $this->insertData($files, 2 * 1024 ** 2, '120', '2024-03-14 08:00:00');
        $this->insertData($database, 4 * 1024 ** 2, '00:03:00', '2024-03-10 08:00:00');
        $this->insertData($other, 1024 ** 3, '60', '2024-03-14 08:00:00');
        $this->insertApiUsage($user, 'GET', '2024-03-15 09:00:00');
        $this->insertApiUsage($user, 'GET', '2024-03-15 09:30:00');
        $this->insertApiUsage($user, 'POST', '2024-03-01 09:00:00');
        $this->insertApiUsage($other->getUser(), 'DELETE', '2024-03-15 09:00:00');
        $client->loginUser($user);

        $crawler = $client->request('GET', '/statistics');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '6 MB');
        self::assertSelectorTextNotContains('body', 'GB');
        self::assertSame('2', self::figure($crawler, 'Active'));
        self::assertSame('1', self::figure($crawler, 'Paused'));
        self::assertSame('1', self::figure($crawler, 'Remote Servers'));

        $backups = self::chartValue($crawler, 'backups');
        self::assertCount(90, $backups['labels']);
        self::assertSame('2024-03-15', end($backups['labels']));
        self::assertSame(1, $backups['files'][88]);
        self::assertSame(1, $backups['database'][84]);
        self::assertSame(2, array_sum($backups['files']) + array_sum($backups['database']));
        self::assertSame(['labels' => ['Database', 'Files'], 'data' => [4, 2]], self::chartValue($crawler, 'sizes'));
        self::assertSame(['labels' => ['2024-03-10', '2024-03-14'], 'data' => [3, 2]], self::chartValue($crawler, 'completion'));

        $api = self::chartValue($crawler, 'api');
        self::assertCount(30, $api['labels']);
        self::assertSame(2, end($api['total']));
        self::assertSame(3, array_sum($api['total']));
        self::assertSame(['GET', 'POST'], array_column($api['methods'], 'label'));
    }

    private function insertData(BackupTask $task, int $size, string $duration, string $createdAt): void
    {
        self::getContainer()->get(Connection::class)->insert('backup_task_data', [
            'backup_task_id' => $task->getId(),
            'size' => $size,
            'duration' => $duration,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function insertApiUsage(User $user, string $method, string $createdAt): void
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

    private static function figure(Crawler $crawler, string $label): string
    {
        return trim($crawler->filterXPath(\sprintf('//h4[normalize-space()="%s"]/following-sibling::div/span[1]', $label))->text());
    }

    /**
     * @return array<string, mixed>
     */
    private static function chartValue(Crawler $crawler, string $name): array
    {
        $json = $crawler->filter('[data-controller="statistics-charts"]')->attr('data-statistics-charts-'.$name.'-value') ?? '';

        return (array) json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }
}
