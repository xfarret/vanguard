<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Security\OAuth\OAuthProviders;
use App\Tests\Factory\UserFactory;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use App\Tests\Factory\UserSuspensionFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * AuthenticationTest de Laravel, plus l'état du compte (CheckAccountState).
 */
final class AuthenticationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SecurityTestTrait;

    public function testTheLoginScreenCanBeRendered(): void
    {
        $client = self::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="email"]');
        self::assertSelectorTextContains('button[type="submit"]', 'Login');
        self::assertSelectorExists('a[href="/forgot-password"]');
        self::assertSelectorTextContains('a[href="/register"]', 'Sign Up');
        self::assertSelectorTextContains('body', 'Vanguard Backup');
        self::assertSelectorNotExists('a[href^="/auth/"]');
        self::assertSelectorTextNotContains('body', 'Terms of Service');
    }

    public function testTheLoginScreenOffersOnlyTheConfiguredProviders(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(OAuthProviders::class, new OAuthProviders(self::getContainer()->get(ClientRegistry::class), [
            'github' => ['id', 'secret'],
            'gitlab' => ['', ''],
            'bitbucket' => ['id', 'secret'],
        ]));

        $crawler = $client->request('GET', '/login');

        self::assertSame(['/auth/github', '/auth/bitbucket'], $crawler->filter('a[href^="/auth/"]')->extract(['href']));
        self::assertSelectorTextContains('body', 'Or continue with');
    }

    public function testAGuestIsRedirectedToTheLoginScreen(): void
    {
        $client = self::createClient();
        $client->request('GET', '/overview');

        self::assertResponseRedirects('/login');
    }

    public function testUsersCanAuthenticateWithTheirLaravelPassword(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        $user = self::laravelUser(['email' => 'test@example.com']);

        self::submitLogin($client, 'test@example.com', 'password');

        self::assertResponseRedirects('/overview');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        $user = UserFactory::find($user->getId());
        self::assertSame('127.0.0.1', $user->getMostRecentLoginIp());
        self::assertNotNull($user->getLastLoginAt());
    }

    public function testUsersCanNotAuthenticateWithAnInvalidPassword(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        self::laravelUser(['email' => 'test@example.com']);

        self::submitLogin($client, 'test@example.com', 'wrong-password');
        $client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', "Oops! We couldn't find an account matching those details.");
        self::assertNull($client->getContainer()->get('security.token_storage')->getToken());
    }

    public function testLoginIsThrottledAfterFiveFailures(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        self::laravelUser(['email' => 'test@example.com']);

        for ($i = 0; $i < 5; ++$i) {
            self::submitLogin($client, 'test@example.com', 'wrong-password');
        }
        self::submitLogin($client, 'test@example.com', 'password');
        $client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Too many attempts.');
    }

    public function testRememberMeSetsACookie(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        self::laravelUser(['email' => 'test@example.com']);

        self::submitLogin($client, 'test@example.com', 'password', remember: true);

        self::assertResponseHasCookie('REMEMBERME');
    }

    public function testUsersCanLogout(): void
    {
        $client = self::createClient();
        $client->loginUser(self::laravelUser());

        $client->request('GET', '/overview');
        $client->clickLink('Log Out');

        self::assertResponseRedirects();
        $client->request('GET', '/overview');
        self::assertResponseRedirects('/login');
    }

    public function testASuspendedUserCannotLogIn(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        $user = self::laravelUser(['email' => 'test@example.com']);
        UserSuspensionFactory::createOne(['user' => $user]);

        self::submitLogin($client, 'test@example.com', 'password');
        $client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Your account has been suspended.');
    }

    public function testAUserSuspendedDuringTheSessionIsLoggedOut(): void
    {
        $client = self::createClient();
        $user = self::laravelUser();
        $client->loginUser($user);
        $client->request('GET', '/overview');
        self::assertResponseIsSuccessful();

        UserSuspensionFactory::createOne(['user' => $user]);
        $client->request('GET', '/overview');

        self::assertResponseRedirects('/login');
    }

    public function testAnExpiredSuspensionDoesNotBlockTheLogin(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        $user = self::laravelUser(['email' => 'test@example.com']);
        UserSuspensionFactory::createOne(['user' => $user, 'suspendedUntil' => new \DateTimeImmutable('-1 hour')]);

        self::submitLogin($client, 'test@example.com', 'password');

        self::assertResponseRedirects('/overview');
    }
}
