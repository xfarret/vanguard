<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Centre d'aide du profil (HelpPageTest de Laravel).
 */
final class HelpPageTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/help');

        self::assertResponseRedirects('/login');
    }

    public function testThePageCanBeVisited(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/help');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'How can we help you?');
        self::assertSelectorExists('a[href="https://docs.vanguardbackup.com"]');
        self::assertSelectorTextContains('[data-instance-badge]', 'Self-hosted');
    }
}
