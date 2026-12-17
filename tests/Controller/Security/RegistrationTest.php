<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * RegistrationTest et WelcomeMailTest de Laravel.
 */
final class RegistrationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SecurityTestTrait;

    public function testTheRegistrationScreenCanBeRendered(): void
    {
        $client = self::createClient();
        $client->request('GET', '/register');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="registration[email]"]');
    }

    public function testNewUsersCanRegisterAndReceiveTheWelcomeMail(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/register');

        $client->submit($crawler->selectButton('Create Account')->form([
            'registration[name]' => 'Test User',
            'registration[email]' => 'test@example.com',
            'registration[plainPassword][first]' => 'password',
            'registration[plainPassword][second]' => 'password',
        ]));

        self::assertResponseRedirects('/overview');
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'Welcome to Vanguard!');
        self::assertEmailHtmlBodyContains($email, 'Hey, Test!');
        self::assertEmailHtmlBodyContains($email, 'http://localhost/remote-servers/create');
        $user = UserFactory::repository()->findOneBy(['email' => 'test@example.com']);
        self::assertNotNull($user);
        self::assertSame('127.0.0.1', $user->getRegistrationIp());
        $client->request('GET', '/overview');
        self::assertResponseIsSuccessful();
    }

    public function testAnEmailCanOnlyBeRegisteredOnce(): void
    {
        $client = self::createClient();
        UserFactory::createOne(['email' => 'test@example.com']);
        $crawler = $client->request('GET', '/register');

        $client->submit($crawler->selectButton('Create Account')->form([
            'registration[name]' => 'Test User',
            'registration[email]' => 'test@example.com',
            'registration[plainPassword][first]' => 'password',
            'registration[plainPassword][second]' => 'password',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'The email has already been taken.');
    }

    public function testRegistrationCanBeDisabled(): void
    {
        $_SERVER['USER_REGISTRATION_ENABLED'] = $_ENV['USER_REGISTRATION_ENABLED'] = 'false';
        try {
            $client = self::createClient();
            $client->request('GET', '/register');

            self::assertSelectorTextContains('body', 'the admin has disabled the registration');
            self::assertSelectorNotExists('input[name="registration[email]"]');
        } finally {
            unset($_SERVER['USER_REGISTRATION_ENABLED'], $_ENV['USER_REGISTRATION_ENABLED']);
        }
    }
}
