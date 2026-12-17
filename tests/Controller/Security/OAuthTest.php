<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Entity\User;
use App\Entity\UserConnection;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\UserSuspensionFactory;
use League\OAuth2\Client\Provider\GithubResourceOwner;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Token\AccessToken;
use Omines\OAuth2\Client\Provider\GitlabResourceOwner;
use PHPUnit\Framework\Attributes\DataProvider;
use Stevenmaguire\OAuth2\Client\Provider\BitbucketResourceOwner;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * GitHubTest, GitLabTest et BitbucketTest de Laravel.
 */
final class OAuthTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SecurityTestTrait;

    /**
     * @return iterable<string, array{string, ResourceOwnerInterface, string}>
     */
    public static function providers(): iterable
    {
        yield 'github' => ['github', new GithubResourceOwner(['id' => 123456, 'email' => 'test@example.com', 'name' => 'Test User']), '123456'];
        yield 'gitlab' => ['gitlab', new GitlabResourceOwner(self::gitlabUser(123456, 'test@example.com', 'Test User'), new AccessToken(['access_token' => 'mock-access-token'])), '123456'];
        yield 'bitbucket' => ['bitbucket', new BitbucketResourceOwner(['uuid' => '{1234-5678}', 'email' => 'test@example.com', 'display_name' => 'Test User']), '{1234-5678}'];
    }

    public function testTheRedirectAsksForTheSocialiteScopes(): void
    {
        $fake = new FakeOAuthClient(null);
        $client = $this->clientWith('github', $fake);

        $client->request('GET', '/auth/github');

        self::assertResponseRedirects('https://provider.example.com/authorize');
        self::assertSame(['user:email'], $fake->requestedScopes);
    }

    #[DataProvider('providers')]
    public function testACallbackCreatesANewUser(string $provider, ResourceOwnerInterface $owner, string $id): void
    {
        $client = $this->clientWith($provider, new FakeOAuthClient($owner));

        $client->request('GET', '/auth/'.$provider.'/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/overview');
        $user = UserFactory::repository()->findOneBy(['email' => 'test@example.com']);
        self::assertNotNull($user);
        self::assertSame('Test User', $user->getName());
        $connection = $this->connection($provider, $id);
        self::assertSame($user->getId(), $connection->getUser()->getId());
        self::assertSame('mock-access-token', $connection->getAccessToken());
        self::assertSame('mock-refresh-token', $connection->getRefreshToken());
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-toaster-target="list"]', 'Account created and authenticated via '.ucfirst($provider).'.');
    }

    #[DataProvider('providers')]
    public function testACallbackLinksAnExistingUserWithTheSameEmail(string $provider, ResourceOwnerInterface $owner, string $id): void
    {
        $client = $this->clientWith($provider, new FakeOAuthClient($owner));
        $user = UserFactory::createOne(['email' => 'test@example.com']);

        $client->request('GET', '/auth/'.$provider.'/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/overview');
        self::assertSame($user->getId(), $this->connection($provider, $id)->getUser()->getId());
        self::assertSame($user->getId(), $this->loggedInUserId($client));
    }

    /**
     * Un profil sans adresse créait un compte à l'adresse vide.
     */
    public function testAProfileWithoutEmailIsRefused(): void
    {
        $client = $this->clientWith('gitlab', new FakeOAuthClient(new GitlabResourceOwner(['email' => ''] + self::gitlabUser(42, '', 'Work'), new AccessToken(['access_token' => 'mock-access-token']))));

        $client->request('GET', '/auth/gitlab/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/login');
        self::assertSame(0, UserFactory::repository()->count([]));
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'An error occurred while connecting to GitLab. Please try again later.');
    }

    public function testACallbackSignsInTheUserOfALinkedAccount(): void
    {
        $client = $this->clientWith('github', new FakeOAuthClient(new GithubResourceOwner(['id' => 123456, 'email' => 'other@example.com'])));
        $user = UserFactory::createOne();
        $this->link($user, '123456');

        $client->request('GET', '/auth/github/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/overview');
        self::assertSame($user->getId(), $this->loggedInUserId($client));
    }

    public function testAnInvalidStateReturnsToTheLoginPage(): void
    {
        $client = $this->clientWith('github', new FakeOAuthClient(null));

        $client->request('GET', '/auth/github/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'GitHub connection was cancelled or invalid.');
    }

    public function testASuspendedUserCannotSignIn(): void
    {
        $client = $this->clientWith('github', new FakeOAuthClient(new GithubResourceOwner(['id' => 123456, 'email' => 'test@example.com'])));
        $user = UserFactory::createOne(['email' => 'test@example.com']);
        UserSuspensionFactory::createOne(['user' => $user]);

        $client->request('GET', '/auth/github/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Your account has been suspended.');
    }

    public function testALoggedInUserLinksAnAccount(): void
    {
        $client = $this->clientWith('gitlab', new FakeOAuthClient(new GitlabResourceOwner(self::gitlabUser(42, 'work@example.com', 'Work'), new AccessToken(['access_token' => 'mock-access-token']))));
        $user = UserFactory::createOne();
        $client->loginUser($user);

        $client->request('GET', '/auth/gitlab/callback?code=abc&state=xyz');

        self::assertResponseRedirects('/profile/connections');
        self::assertSame($user->getId(), $this->connection('gitlab', '42')->getUser()->getId());
    }

    public function testAnUnknownProviderIsNotFound(): void
    {
        $client = self::createClient();
        $client->request('GET', '/auth/facebook');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array{id: int, is_admin: bool, name: string, username: string, email: string, avatar_url: string, web_url: string, state: string, external: bool}
     */
    private static function gitlabUser(int $id, string $email, string $name): array
    {
        return ['id' => $id, 'is_admin' => false, 'name' => $name, 'username' => 'user'.$id, 'email' => $email, 'avatar_url' => '', 'web_url' => '', 'state' => 'active', 'external' => false];
    }

    private function clientWith(string $provider, FakeOAuthClient $fake): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set('knpu.oauth2.client.'.$provider, $fake);

        return $client;
    }

    private function connection(string $provider, string $id): UserConnection
    {
        $connection = self::getContainer()->get('doctrine')->getRepository(UserConnection::class)->findOneBy(['providerName' => $provider, 'providerUserId' => $id]);
        self::assertInstanceOf(UserConnection::class, $connection);

        return $connection;
    }

    private function link(User $user, string $id): void
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->persist(new UserConnection()->setUser($user)->setProviderName('github')->setProviderUserId($id));
        $em->flush();
    }

    private function loggedInUserId(KernelBrowser $client): ?int
    {
        $user = $client->getContainer()->get('security.token_storage')->getToken()?->getUser();

        return $user instanceof User ? $user->getId() : null;
    }
}
