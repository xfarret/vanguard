<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Service\VanguardService;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Bilan de l'année du profil (YearInReviewTest de Laravel).
 */
final class YearInReviewTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/year-in-review');

        self::assertResponseRedirects('/login');
    }

    public function testThePageRedirectsToTheProfileWhenTheFeatureIsDisabled(): void
    {
        self::mockTime('2024-12-15 10:00:00');
        $client = $this->client(false);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/year-in-review');

        self::assertResponseRedirects('/profile');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Sorry! You cannot view your Year in Review at this time. Please check back later.');
    }

    public function testThePageRedirectsOutsideOfTheEligibleDates(): void
    {
        self::mockTime('2024-11-30 10:00:00');
        $client = $this->client(true);
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/year-in-review');

        self::assertResponseRedirects('/profile');
    }

    public function testThePageCanBeVisitedInDecember(): void
    {
        self::mockTime('2024-12-15 10:00:00');
        $client = $this->client(true);
        $client->loginUser(UserFactory::createOne(['name' => 'Ada Lovelace']));

        $client->request('GET', '/profile/year-in-review');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-live-name-value="Profile:YearInReview"] h3', 'Year in Review for 2024');
        self::assertSelectorTextContains('body', 'Hey, Ada!');
        self::assertSelectorExists('a[href="/profile/year-in-review"]');
    }

    public function testTheStatisticsOfTheYearAreGeneratedForTheUser(): void
    {
        self::mockTime('2024-12-15 10:00:00');
        $client = $this->client(true);
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $oldTask = BackupTaskFactory::createOne(['user' => $user]);
        $other = BackupTaskFactory::createOne();
        $connection = self::getContainer()->get(Connection::class);
        $connection->update('backup_tasks', ['created_at' => '2024-02-01 10:00:00'], ['id' => $task->getId()]);
        $connection->update('backup_tasks', ['created_at' => '2023-06-01 10:00:00'], ['id' => $oldTask->getId()]);
        $connection->update('backup_tasks', ['created_at' => '2024-02-01 10:00:00'], ['id' => $other->getId()]);
        foreach ([['2024-03-01', true], ['2024-04-01', false], ['2023-12-31', true]] as [$day, $successful]) {
            $log = BackupTaskLogFactory::createOne(['backupTask' => $task]);
            $connection->update('backup_task_logs', ['created_at' => $day.' 10:00:00', 'successful_at' => $successful ? $day.' 10:05:00' : null], ['id' => $log->getId()]);
        }
        BackupTaskLogFactory::createOne(['backupTask' => $other]);
        foreach ([[$task, 3 * 1024 ** 2, '2024-03-01'], [$task, 1024 ** 2, '2023-12-31'], [$other, 1024 ** 3, '2024-03-01']] as [$owner, $size, $day]) {
            $connection->insert('backup_task_data', ['backup_task_id' => $owner->getId(), 'size' => $size, 'duration' => '60', 'created_at' => $day.' 10:05:00', 'updated_at' => $day.' 10:05:00']);
        }

        $component = $this->createLiveComponent('Profile:YearInReview', client: $client)->actingAs($user);
        $html = (string) $component->call('generateYearInReviewData')->render();

        self::assertMatchesRegularExpression('/Backup Tasks Created<\/h1>\s*<p[^>]*>1<\/p>/', $html);
        self::assertMatchesRegularExpression('/Backup Tasks Ran<\/h1>\s*<p[^>]*>2<\/p>/', $html);
        self::assertMatchesRegularExpression('/Successful Backups<\/h1>\s*<p[^>]*>1<\/p>/', $html);
        self::assertMatchesRegularExpression('/Total Data Backed Up<\/h1>\s*<p[^>]*>3 MB<\/p>/', $html);
        self::assertStringContainsString('We hope you enjoy using Vanguard in 2025.', $html);

    }

    /**
     * Le noyau n'est pas relancé entre les requêtes : le service remplacé reste.
     */
    private function client(bool $yearInReview): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(VanguardService::class, new VanguardService('/nonexistent/key', '', 'https://vanguard.test', '', $yearInReview, new Clock()));

        return $client;
    }
}
