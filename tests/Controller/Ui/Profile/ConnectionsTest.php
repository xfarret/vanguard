<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\User;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\UserConnectionFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Comptes liés du profil (ConnectionsTest de Laravel).
 */
final class ConnectionsTest extends WebTestCase
{
    use BrowserEventsTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const array ENV = ['GITHUB_CLIENT_ID', 'GITHUB_CLIENT_SECRET', 'GITLAB_CLIENT_ID', 'GITLAB_CLIENT_SECRET'];

    protected function tearDown(): void
    {
        foreach (self::ENV as $name) {
            unset($_ENV[$name]);
        }
        parent::tearDown();
    }

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/connections');

        self::assertResponseRedirects('/login');
    }

    public function testThePageCanBeVisited(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/connections');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'External Service Connections');
        self::assertSelectorExists('[data-live-name-value="Profile:ConnectionsManager"]');
    }

    public function testOnlyConfiguredProvidersAreShown(): void
    {
        self::configure('GITHUB');
        $client = self::createClient();

        $crawler = $this->manager($client, UserFactory::createOne())->render()->crawler();

        self::assertCount(1, $crawler->filter('[data-provider="github"]'));
        self::assertCount(0, $crawler->filter('[data-provider="gitlab"]'));
        self::assertStringContainsString('GitHub', $crawler->text());
        self::assertStringContainsString('Connect', $crawler->text());
    }

    public function testGitLabIsShownWhenConfigured(): void
    {
        self::configure('GITLAB');
        $client = self::createClient();

        $crawler = $this->manager($client, UserFactory::createOne())->render()->crawler();

        self::assertStringContainsString('GitLab', $crawler->filter('[data-provider="gitlab"]')->text());
    }

    public function testAConnectButtonIsShownForProvidersNotLinked(): void
    {
        self::configure('GITHUB');
        $client = self::createClient();

        $text = $this->manager($client, UserFactory::createOne())->render()->crawler()->text();

        self::assertStringContainsString('Connect', $text);
        self::assertStringNotContainsString('Disconnect', $text);
    }

    public function testConnectRedirectsToTheProvider(): void
    {
        $client = self::createClient();

        $this->manager($client, UserFactory::createOne())->call('connect', ['provider' => 'github']);

        self::assertResponseRedirects('/auth/github');
    }

    public function testAnUnsupportedProviderCannotBeConnected(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())->call('connect', ['provider' => 'invalid-provider']);

        self::assertSame(['type' => 'error', 'message' => 'Unsupported provider: invalid-provider'], self::dispatchedToast($component->render()));
    }

    public function testALinkedAccountShowsItsDetails(): void
    {
        self::configure('GITHUB');
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set('http_client', new MockHttpClient(new JsonMockResponse(['login' => 'octocat', 'html_url' => 'https://github.com/octocat', 'avatar_url' => 'https://avatars.example/octocat.png'])));
        $user = UserFactory::createOne();
        UserConnectionFactory::createOne(['user' => $user, 'providerName' => 'github']);
        self::forgetAccountDetails($user);

        $crawler = $this->manager($client, $user)->render()->crawler();

        self::assertStringContainsString('Disconnect', $crawler->text());
        self::assertStringContainsString('Refresh Token', $crawler->text());
        self::assertSame('https://github.com/octocat', $crawler->filter('[data-provider="github"] a')->attr('href'));
        self::assertStringContainsString('octocat', $crawler->filter('[data-provider="github"] a')->text());
    }

    public function testAnAccountCanBeUnlinked(): void
    {
        self::configure('GITHUB');
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set('http_client', new MockHttpClient(new JsonMockResponse([], ['http_code' => 500])));
        $user = UserFactory::createOne();
        UserConnectionFactory::createOne(['user' => $user, 'providerName' => 'github']);

        $component = $this->manager($client, $user)->call('disconnect', ['provider' => 'github']);

        self::assertSame(['type' => 'success', 'message' => 'Github account unlinked successfully!'], self::dispatchedToast($component->render()));
        self::assertCount(0, UserConnectionFactory::all());
        $text = $component->render()->crawler()->text();
        self::assertStringNotContainsString('Disconnect', $text);
        self::assertStringContainsString('Connect', $text);
    }

    public function testUnlinkingAProviderThatIsNotLinkedShowsAnError(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())->call('disconnect', ['provider' => 'github']);

        self::assertSame(['type' => 'error', 'message' => 'No active connection found for github.'], self::dispatchedToast($component->render()));
    }

    public function testUnlinkingAnUnsupportedProviderShowsAnError(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())->call('disconnect', ['provider' => 'invalid-provider']);

        self::assertSame(['type' => 'error', 'message' => 'No active connection found for invalid-provider.'], self::dispatchedToast($component->render()));
    }

    public function testTheRefreshButtonIsHiddenWithoutARefreshToken(): void
    {
        self::configure('GITHUB');
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set('http_client', new MockHttpClient(new JsonMockResponse([], ['http_code' => 500])));
        $user = UserFactory::createOne();
        UserConnectionFactory::createOne(['user' => $user, 'providerName' => 'github', 'refreshToken' => null]);

        $text = $this->manager($client, $user)->render()->crawler()->text();

        self::assertStringContainsString('Disconnect', $text);
        self::assertStringNotContainsString('Refresh Token', $text);
    }

    public function testRefreshingAnUnsupportedProviderShowsAnError(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())->call('refresh', ['provider' => 'invalid-provider']);

        self::assertSame(['type' => 'error', 'message' => 'Unable to refresh token. Please re-link your account.'], self::dispatchedToast($component->render()));
    }

    public function testRefreshingWithoutARefreshTokenShowsAnError(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        UserConnectionFactory::createOne(['user' => $user, 'providerName' => 'github', 'refreshToken' => null]);

        $component = $this->manager($client, $user)->call('refresh', ['provider' => 'github']);

        self::assertSame(['type' => 'error', 'message' => 'Unable to refresh token. Please re-link your account.'], self::dispatchedToast($component->render()));
    }

    private function manager(KernelBrowser $client, User $user): TestLiveComponent
    {
        return $this->createLiveComponent('Profile:ConnectionsManager', client: $client)->actingAs($user);
    }

    /**
     * Les détails du compte restent 15 minutes dans cache.app (Redis), et les identifiants
     * repartent de 1 à chaque test.
     */
    private static function forgetAccountDetails(User $user): void
    {
        self::getContainer()->get('cache.app')->delete(\sprintf('provider_data.github.user.%d', $user->getId()));
    }

    private static function configure(string $provider): void
    {
        $_ENV[$provider.'_CLIENT_ID'] = 'fake-client-id';
        $_ENV[$provider.'_CLIENT_SECRET'] = 'fake-client-secret';
    }
}
