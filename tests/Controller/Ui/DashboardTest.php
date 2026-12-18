<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tableau de bord et étapes de démarrage (dashboard.blade.php, OverviewController).
 */
final class DashboardTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testAUserWithoutTasksSeesTheStepsToGetStarted(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        RemoteServerFactory::createOne(['user' => $user]);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/overview');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h2', 'Steps to Get Started');
        self::assertSelectorTextContains('nav', 'Get Started');
        self::assertSelectorTextContains('nav', 'Servers');
        self::assertSelectorTextNotContains('nav', 'Backup Tasks');
        self::assertCount(1, $crawler->filter('a[href="/backup-destinations/create"]'));
        self::assertCount(0, $crawler->filter('a[href="/backup-tasks/create"]'));
    }

    public function testTheThirdStepOpensOnceAServerAndADestinationExist(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        RemoteServerFactory::createOne(['user' => $user]);
        BackupDestinationFactory::createOne(['user' => $user]);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/overview');

        self::assertCount(1, $crawler->filter('a[href="/backup-tasks/create"]'));
    }

    public function testAUserWithTasksSeesTheDashboard(): void
    {
        self::mockTime('2024-01-02 08:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne(['name' => 'Ada Lovelace']);
        $task = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Nightly files', 'timeToRunAt' => '12:00']);
        $log = BackupTaskLogFactory::createOne(['backupTask' => $task]);
        self::getContainer()->get(Connection::class)->update('backup_task_logs', ['created_at' => '2024-01-02 07:30:00'], ['id' => $log->getId()]);
        BackupTaskFactory::createOne(['label' => 'Other user task']);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/overview');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h3', 'Good morning, Ada!');
        self::assertSelectorTextContains('body', '1 backup has been completed today');
        self::assertSelectorTextContains('body', 'Coming Up Next');
        self::assertSelectorTextContains('body', 'Nightly files');
        self::assertSelectorTextContains('body', 'Tuesday, 2 January 2024 12:00');
        self::assertSelectorTextNotContains('body', 'Other user task');
        self::assertCount(1, $crawler->filter('[data-controller="dashboard-charts"]'));
    }

    public function testTheLayoutShowsTheAdminLinksToAdministratorsOnly(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/overview');

        self::assertSelectorNotExists('a[href="/admin/users"]');
    }

    public function testTheUserMenuLinksPreferencesToTheScripts(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $crawler = $client->request('GET', '/overview');

        $links = $crawler->filter('a[href="/scripts"]')->each(static fn ($link): string => trim($link->text()));
        self::assertSame(['Preferences', 'Preferences'], $links);
    }

    public function testTheHomePageRedirectsToTheOverview(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/');

        self::assertResponseRedirects('/overview');
    }
}
