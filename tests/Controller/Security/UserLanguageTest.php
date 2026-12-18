<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Langue de l'utilisateur (middleware UserLanguage et LanguageTest de Laravel).
 */
final class UserLanguageTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testPagesUseTheLanguageOfTheUser(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne(['language' => 'fr']));

        $client->request('GET', '/overview');

        self::assertSelectorTextContains('a[href^="/logout"]', 'Se déconnecter');
        self::assertSelectorExists('html[lang="fr"]');
    }

    public function testTheInterfaceStaysInEnglishWhenTheUserKeepsTheLanguageForEmails(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne(['language' => 'fr', 'languageForInterface' => false]));

        $client->request('GET', '/overview');

        self::assertSelectorTextContains('a[href^="/logout"]', 'Log Out');
        self::assertSelectorExists('html[lang="en"]');
    }

    public function testGuestPagesStayInEnglish(): void
    {
        $client = self::createClient();

        $client->request('GET', '/login', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']);

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('button', 'Login');
    }

    public function testAnUnknownLanguageFallsBackToEnglish(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne(['language' => 'xx']));

        $client->request('GET', '/overview');

        self::assertSelectorTextContains('a[href^="/logout"]', 'Log Out');
    }
}
