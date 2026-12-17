<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Admin;

use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Kernel;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Détails de l'instance (AdminInstanceDetailsTest).
 */
final class InstanceDetailsTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/admin/instance-details');

        self::assertResponseRedirects('/login');
    }

    public function testUsersGetANotFoundPage(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/instance-details');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAdministratorsSeeTheDetailsOfTheInstance(): void
    {
        $client = self::createClient();
        $admin = UserFactory::createOne(['email' => 'admin@example.com']);
        BackupTaskFactory::createMany(2);
        $client->loginUser($admin);

        $client->request('GET', '/admin/instance-details');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'System Information');
        self::assertSelectorTextContains('body', \PHP_VERSION);
        self::assertSelectorTextContains('body', 'Symfony Version');
        self::assertSelectorTextContains('body', Kernel::VERSION);
        self::assertSelectorTextContains('body', 'Messenger Workers');
        self::assertSelectorTextContains('body', 'Type: pgsql');
        self::assertSelectorTextNotContains('body', 'Laravel Pulse');
        self::assertSame('2', self::detail($client->getCrawler(), 'Administrators'));
        self::assertSame((string) UserFactory::count(), self::detail($client->getCrawler(), 'Total Users'));
        self::assertSame('2', self::detail($client->getCrawler(), 'Total Backup Tasks'));
    }

    private static function detail(Crawler $crawler, string $title): string
    {
        return trim($crawler->filterXPath(\sprintf('//h3[normalize-space()="%s"]/following-sibling::p[1]', $title))->text());
    }
}
