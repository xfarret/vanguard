<?php

declare(strict_types=1);

namespace App\Security\OAuth;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Les trois fournisseurs de Laravel, avec le flux « authorization code » et les scopes
 * par défaut de Socialite. Écrit avec HttpClient : les clients OAuth de la PHP League
 * dépendent de Guzzle.
 */
final readonly class OAuthProviders
{
    public const array SCOPES = [
        'github' => ['user:email'],
        'gitlab' => ['read_user'],
        'bitbucket' => ['email'],
    ];

    public const array NAMES = [
        'github' => 'GitHub',
        'gitlab' => 'GitLab',
        'bitbucket' => 'Bitbucket',
    ];

    private const array AUTHORIZE_URLS = [
        'github' => 'https://github.com/login/oauth/authorize',
        'gitlab' => 'https://gitlab.com/oauth/authorize',
        'bitbucket' => 'https://bitbucket.org/site/oauth2/authorize',
    ];

    private const array TOKEN_URLS = [
        'github' => 'https://github.com/login/oauth/access_token',
        'gitlab' => 'https://gitlab.com/oauth/token',
        'bitbucket' => 'https://bitbucket.org/site/oauth2/access_token',
    ];

    private const string STATE_SESSION_KEY = 'oauth.state';

    /**
     * @param array<string, array{id: string, secret: string}> $clients
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        private RequestStack $requestStack,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
        #[Autowire('%app.oauth_clients%')]
        private array $clients,
    ) {
    }

    public function redirect(string $provider): RedirectResponse
    {
        $state = bin2hex(random_bytes(20));
        $this->requestStack->getSession()->set(self::STATE_SESSION_KEY, $state);

        return new RedirectResponse(self::AUTHORIZE_URLS[$provider].'?'.http_build_query([
            'client_id' => $this->clients[$provider]['id'],
            'redirect_uri' => $this->callbackUrl($provider),
            'scope' => implode(' ', self::SCOPES[$provider]),
            'response_type' => 'code',
            'state' => $state,
        ]));
    }

    /**
     * Vérifie l'état, échange le code de la requête courante contre un jeton, puis lit le
     * compte.
     *
     * @throws InvalidStateException                                       si l'état ne correspond pas ou si l'accès est refusé
     * @throws \Symfony\Contracts\HttpClient\Exception\ExceptionInterface si le fournisseur répond en erreur
     */
    public function fetchProfile(string $provider): OAuthProfile
    {
        $request = $this->requestStack->getCurrentRequest() ?? throw new \LogicException('No request.');
        $expected = $request->getSession()->remove(self::STATE_SESSION_KEY);
        $state = $request->query->getString('state');
        if (!\is_string($expected) || '' === $state || !hash_equals($expected, $state) || $request->query->has('error')) {
            throw new InvalidStateException('The OAuth state is invalid or the access was denied.');
        }

        $token = $this->accessToken($provider, $request);
        $accessToken = \is_string($token['access_token'] ?? null) ? $token['access_token'] : throw new \UnexpectedValueException('The OAuth provider did not return an access token.');
        [$id, $email, $name] = match ($provider) {
            'github' => $this->githubUser($accessToken),
            'gitlab' => $this->gitlabUser($accessToken),
            'bitbucket' => $this->bitbucketUser($accessToken),
            default => throw new \InvalidArgumentException(\sprintf('Unknown OAuth provider "%s".', $provider)),
        };
        $scope = $token['scope'] ?? $token['scopes'] ?? null;
        $expiresIn = $token['expires_in'] ?? null;

        return new OAuthProfile(
            provider: $provider,
            id: $id,
            email: $email,
            name: $name,
            accessToken: $accessToken,
            refreshToken: \is_string($token['refresh_token'] ?? null) ? $token['refresh_token'] : null,
            tokenExpiresAt: is_numeric($expiresIn) ? $this->clock->now()->modify(\sprintf('+%d seconds', (int) $expiresIn)) : null,
            scopes: \is_string($scope) && '' !== $scope ? preg_split('/[\s,]+/', $scope, flags: \PREG_SPLIT_NO_EMPTY) ?: null : null,
        );
    }

    /**
     * Bitbucket attend les identifiants du client en authentification Basic, comme le fait
     * Socialite.
     *
     * @return array<string, mixed>
     */
    private function accessToken(string $provider, Request $request): array
    {
        $body = [
            'grant_type' => 'authorization_code',
            'code' => $request->query->getString('code'),
            'redirect_uri' => $this->callbackUrl($provider),
        ];
        $options = ['headers' => ['Accept' => 'application/json']];
        if ('bitbucket' === $provider) {
            $options['auth_basic'] = [$this->clients[$provider]['id'], $this->clients[$provider]['secret']];
        } else {
            $body += ['client_id' => $this->clients[$provider]['id'], 'client_secret' => $this->clients[$provider]['secret']];
        }

        $token = $this->httpClient->request('POST', self::TOKEN_URLS[$provider], $options + ['body' => $body])->toArray();
        if (isset($token['error'])) {
            throw new \UnexpectedValueException(\sprintf('The OAuth provider refused the code: %s', \is_string($token['error']) ? $token['error'] : 'unknown error'));
        }

        return $token;
    }

    /**
     * L'adresse vient de /user/emails quand le profil ne la rend pas publique : seule
     * l'adresse principale vérifiée compte, comme dans Socialite. Une adresse non vérifiée
     * permettrait de prendre un compte Vanguard qui a la même adresse.
     *
     * @return array{string, ?string, ?string}
     */
    private function githubUser(string $accessToken): array
    {
        $user = $this->get('https://api.github.com/user', $accessToken, 'application/vnd.github.v3+json');
        $email = self::string($user, 'email');
        if (null === $email) {
            foreach ($this->get('https://api.github.com/user/emails', $accessToken, 'application/vnd.github.v3+json') as $address) {
                if (\is_array($address) && true === ($address['primary'] ?? null) && true === ($address['verified'] ?? null)) {
                    $email = self::string($address, 'email');
                }
            }
        }

        return [self::id($user, 'id'), $email, self::string($user, 'name')];
    }

    /**
     * @return array{string, ?string, ?string}
     */
    private function gitlabUser(string $accessToken): array
    {
        $user = $this->get('https://gitlab.com/api/v4/user', $accessToken);

        return [self::id($user, 'id'), self::string($user, 'email'), self::string($user, 'name')];
    }

    /**
     * Le profil Bitbucket ne contient pas l'adresse : seule l'adresse principale confirmée
     * compte, comme dans Socialite.
     *
     * @return array{string, ?string, ?string}
     */
    private function bitbucketUser(string $accessToken): array
    {
        $user = $this->get('https://api.bitbucket.org/2.0/user', $accessToken);
        $emails = $this->get('https://api.bitbucket.org/2.0/user/emails', $accessToken)['values'] ?? [];
        $email = null;
        foreach (\is_array($emails) ? $emails : [] as $address) {
            if (\is_array($address) && 'email' === ($address['type'] ?? null) && true === ($address['is_primary'] ?? null) && true === ($address['is_confirmed'] ?? null)) {
                $email = self::string($address, 'email');
            }
        }

        return [self::id($user, 'uuid'), $email, self::string($user, 'display_name')];
    }

    /**
     * @return array<mixed>
     */
    private function get(string $url, string $accessToken, string $accept = 'application/json'): array
    {
        return $this->httpClient->request('GET', $url, ['auth_bearer' => $accessToken, 'headers' => ['Accept' => $accept]])->toArray();
    }

    private function callbackUrl(string $provider): string
    {
        return $this->urlGenerator->generate('oauth_callback', ['provider' => $provider], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /**
     * @param array<mixed> $data
     */
    private static function id(array $data, string $key): string
    {
        $id = $data[$key] ?? null;

        return \is_string($id) || \is_int($id) ? (string) $id : throw new \UnexpectedValueException('The OAuth profile has no identifier.');
    }

    /**
     * @param array<mixed> $data
     */
    private static function string(array $data, string $key): ?string
    {
        return \is_string($data[$key] ?? null) && '' !== $data[$key] ? $data[$key] : null;
    }
}
