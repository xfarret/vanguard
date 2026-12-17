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
        $client->loginUser(UserFactory::createOne(['language' => 'da']));

        $client->request('GET', '/overview');

        self::assertSelectorTextContains('a[href^="/logout"]', 'Log ud');
    }

    public function testAnUnknownLanguageFallsBackToEnglish(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne(['language' => 'xx']));

        $client->request('GET', '/overview');

        self::assertSelectorTextContains('a[href^="/logout"]', 'Log Out');
    }
}
