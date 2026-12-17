<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Entity\User;
use App\Entity\UserConnection;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\UserSuspensionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * GitHubTest, GitLabTest et BitbucketTest de Laravel. Les fournisseurs sont joués par
 * MockHttpClient, et chaque test suit le flux complet : redirection, puis retour avec
 * l'état reçu.
 */
final class OAuthTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const array TOKEN = ['access_token' => 'mock-access-token', 'refresh_token' => 'mock-refresh-token', 'expires_in' => 3600, 'scope' => 'user:email'];

    private const array GITHUB = [
        'https://github.com/login/oauth/access_token' => self::TOKEN,
        'https://api.github.com/user' => ['id' => 123456, 'email' => 'test@example.com', 'name' => 'Test User'],
    ];

    /** @var list<array{string, string, array<mixed>}> */
    private array $requests = [];

    /**
     * @return iterable<string, array{string, array<string, array<mixed>>, string}>
     */
    public static function providers(): iterable
    {
        yield 'github' => ['github', self::GITHUB, '123456'];
        yield 'gitlab' => ['gitlab', [
            'https://gitlab.com/oauth/token' => self::TOKEN,
            'https://gitlab.com/api/v4/user' => ['id' => 123456, 'email' => 'test@example.com', 'name' => 'Test User'],
        ], '123456'];
        yield 'bitbucket' => ['bitbucket', [
            'https://bitbucket.org/site/oauth2/access_token' => self::TOKEN,
            'https://api.bitbucket.org/2.0/user' => ['uuid' => '{1234-5678}', 'display_name' => 'Test User'],
            'https://api.bitbucket.org/2.0/user/emails' => ['values' => [
                ['type' => 'email', 'email' => 'old@example.com', 'is_primary' => false, 'is_confirmed' => true],
                ['type' => 'email', 'email' => 'test@example.com', 'is_primary' => true, 'is_confirmed' => true],
            ]],
        ], '{1234-5678}'];
    }

    public function testTheRedirectAsksForTheSocialiteScopes(): void
    {
        $client = $this->clientWith([]);

        $client->request('GET', '/auth/github');

        $location = (string) $client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://github.com/login/oauth/authorize?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame('user:email', $query['scope']);
        self::assertSame('code', $query['response_type']);
        self::assertSame('http://localhost/auth/github/callback', $query['redirect_uri']);
        self::assertIsString($query['state']);
        self::assertSame(40, \strlen($query['state']));
    }

    /**
     * @param array<string, array<mixed>> $responses
     */
    #[DataProvider('providers')]
    public function testACallbackCreatesANewUser(string $provider, array $responses, string $id): void
    {
        $client = $this->clientWith($responses);

        $this->returnFromProvider($client, $provider);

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
        self::assertSelectorTextContains('[role="alert"]', 'Account created and authenticated via '.ucfirst($provider).'.');
    }

    public function testTheTokenRequestCarriesTheCodeAndTheClientCredentials(): void
    {
        $client = $this->clientWith(self::GITHUB);

        $this->returnFromProvider($client, 'github');

        [$method, $url, $options] = $this->requests[0];
        self::assertSame(['POST', 'https://github.com/login/oauth/access_token'], [$method, $url]);
        self::assertIsString($options['body']);
        parse_str($options['body'], $body);
        self::assertSame('abc', $body['code']);
        self::assertSame('authorization_code', $body['grant_type']);
        self::assertSame('http://localhost/auth/github/callback', $body['redirect_uri']);
    }

    /**
     * @param array<string, array<mixed>> $responses
     */
    #[DataProvider('providers')]
    public function testACallbackLinksAnExistingUserWithTheSameEmail(string $provider, array $responses, string $id): void
    {
        $client = $this->clientWith($responses);
        $user = UserFactory::createOne(['email' => 'test@example.com']);

        $this->returnFromProvider($client, $provider);

        self::assertResponseRedirects('/overview');
        self::assertSame($user->getId(), $this->connection($provider, $id)->getUser()->getId());
        self::assertSame($user->getId(), $this->loggedInUserId($client));
    }

    public function testThePrimaryGithubEmailIsUsedOnlyWhenVerified(): void
    {
        $responses = [
            'https://github.com/login/oauth/access_token' => self::TOKEN,
            'https://api.github.com/user' => ['id' => 123456, 'email' => null, 'name' => 'Test User'],
            'https://api.github.com/user/emails' => [['email' => 'victim@example.com', 'primary' => true, 'verified' => false]],
        ];
        $client = $this->clientWith($responses);
        UserFactory::createOne(['email' => 'victim@example.com']);

        $this->returnFromProvider($client, 'github');

        self::assertResponseRedirects('/login');
        self::assertNull($this->loggedInUserId($client));
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'An error occurred while connecting to GitHub. Please try again later.');
    }

    public function testACallbackSignsInTheUserOfALinkedAccount(): void
    {
        $client = $this->clientWith([
            'https://github.com/login/oauth/access_token' => self::TOKEN,
            'https://api.github.com/user' => ['id' => 123456, 'email' => 'other@example.com'],
        ]);
        $user = UserFactory::createOne();
        $this->link($user, '123456');

        $this->returnFromProvider($client, 'github');

        self::assertResponseRedirects('/overview');
        self::assertSame($user->getId(), $this->loggedInUserId($client));
    }

    public function testAnInvalidStateReturnsToTheLoginPage(): void
    {
        $client = $this->clientWith(self::GITHUB);
        $client->request('GET', '/auth/github');

        $client->request('GET', '/auth/github/callback?code=abc&state=forged');

        self::assertResponseRedirects('/login');
        self::assertSame([], $this->requests);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'GitHub connection was cancelled or invalid.');
    }

    public function testADeniedAccessReturnsToTheLoginPage(): void
    {
        $client = $this->clientWith([]);

        $this->returnFromProvider($client, 'github', ['error' => 'access_denied']);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'GitHub connection was cancelled or invalid.');
    }

    public function testASuspendedUserCannotSignIn(): void
    {
        $client = $this->clientWith(self::GITHUB);
        $user = UserFactory::createOne(['email' => 'test@example.com']);
        UserSuspensionFactory::createOne(['user' => $user]);

        $this->returnFromProvider($client, 'github');

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Your account has been suspended.');
    }

    public function testALoggedInUserLinksAnAccount(): void
    {
        $client = $this->clientWith([
            'https://gitlab.com/oauth/token' => self::TOKEN,
            'https://gitlab.com/api/v4/user' => ['id' => 42, 'email' => 'work@example.com', 'name' => 'Work'],
        ]);
        $user = UserFactory::createOne();
        $client->loginUser($user);

        $this->returnFromProvider($client, 'gitlab');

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
     * @param array<string, array<mixed>> $responses réponse JSON par URL
     */
    private function clientWith(array $responses): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set('http_client', new MockHttpClient(function (string $method, string $url, array $options) use ($responses): ResponseInterface {
            $this->requests[] = [$method, $url, $options];

            return new JsonMockResponse($responses[$url] ?? throw new \LogicException('Unexpected request to '.$url));
        }));

        return $client;
    }

    /**
     * @param array<string, string> $query
     */
    private function returnFromProvider(KernelBrowser $client, string $provider, array $query = []): void
    {
        $client->request('GET', '/auth/'.$provider);
        parse_str((string) parse_url((string) $client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $authorize);

        $client->request('GET', '/auth/'.$provider.'/callback?'.http_build_query($query + ['code' => 'abc', 'state' => $authorize['state']]));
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
