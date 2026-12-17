<?php

declare(strict_types=1);

namespace App\Security\OAuth;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Exception\InvalidStateException;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\GithubResourceOwner;
use League\OAuth2\Client\Token\AccessToken;
use Stevenmaguire\OAuth2\Client\Provider\BitbucketResourceOwner;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Les trois fournisseurs de Laravel, avec les scopes par défaut de Socialite.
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

    /**
     * @param array<string, array{string, string}> $credentials identifiant et secret de chaque fournisseur
     */
    public function __construct(
        private ClientRegistry $clients,
        #[Autowire([
            'github' => ['%env(GITHUB_CLIENT_ID)%', '%env(GITHUB_CLIENT_SECRET)%'],
            'gitlab' => ['%env(GITLAB_CLIENT_ID)%', '%env(GITLAB_CLIENT_SECRET)%'],
            'bitbucket' => ['%env(BITBUCKET_CLIENT_ID)%', '%env(BITBUCKET_CLIENT_SECRET)%'],
        ])]
        private array $credentials,
    ) {
    }

    /**
     * Fournisseurs dont l'identifiant et le secret sont renseignés, comme les tests
     * config('services.github.client_id') de Laravel.
     *
     * @return list<string>
     */
    public function configured(): array
    {
        return array_keys(array_filter($this->credentials, static fn (array $credentials): bool => '' !== $credentials[0] && '' !== $credentials[1]));
    }

    /**
     * Nouveau jeton à partir du jeton de rafraîchissement (refreshToken() de Socialite).
     *
     * @throws IdentityProviderException si le fournisseur refuse le jeton
     */
    public function refreshToken(string $provider, string $refreshToken): AccessToken
    {
        $token = $this->clients->getClient($provider)->getOAuth2Provider()->getAccessToken('refresh_token', ['refresh_token' => $refreshToken]);
        if (!$token instanceof AccessToken) {
            throw new \UnexpectedValueException('Unexpected access token type.');
        }

        return $token;
    }

    public function redirect(string $provider): RedirectResponse
    {
        return $this->clients->getClient($provider)->redirect(self::SCOPES[$provider], []);
    }

    /**
     * Échange le code de la requête courante contre un jeton, puis lit le compte.
     *
     * @throws InvalidStateException      si l'état ne correspond pas
     * @throws IdentityProviderException si le fournisseur refuse le code ou le jeton
     */
    public function fetchProfile(string $provider): OAuthProfile
    {
        $client = $this->clients->getClient($provider);
        $token = $client->getAccessToken();
        $owner = $client->fetchUserFromToken($token);
        $data = $owner->toArray();
        $email = isset($data['email']) && \is_string($data['email']) && '' !== $data['email'] ? $data['email'] : null;
        if (null === $email && $owner instanceof GithubResourceOwner) {
            $email = $this->githubPrimaryEmail($client->getOAuth2Provider(), $token);
        } elseif (null === $email && $owner instanceof BitbucketResourceOwner) {
            $email = $this->bitbucketPrimaryEmail($client->getOAuth2Provider(), $token);
        }
        $name = $data['name'] ?? $data['display_name'] ?? null;
        $scope = $token->getValues()['scope'] ?? null;
        $expires = $token->getExpires();

        return new OAuthProfile(
            provider: $provider,
            id: (string) $owner->getId(),
            email: $email,
            name: \is_string($name) && '' !== $name ? $name : null,
            accessToken: $token->getToken(),
            refreshToken: $token->getRefreshToken(),
            tokenExpiresAt: null === $expires ? null : new \DateTimeImmutable('@'.$expires),
            scopes: \is_string($scope) && '' !== $scope ? preg_split('/[\s,]+/', $scope, flags: \PREG_SPLIT_NO_EMPTY) ?: null : null,
        );
    }

    /**
     * Adresse principale vérifiée, quand le profil GitHub ne la rend pas publique (comme
     * Socialite avec le scope user:email).
     */
    private function githubPrimaryEmail(AbstractProvider $provider, AccessToken $token): ?string
    {
        $request = $provider->getAuthenticatedRequest('GET', 'https://api.github.com/user/emails', $token);
        $emails = $provider->getParsedResponse($request);
        if (!\is_array($emails)) {
            return null;
        }
        foreach ($emails as $email) {
            if (\is_array($email) && ($email['primary'] ?? false) && ($email['verified'] ?? false) && \is_string($email['email'] ?? null)) {
                return $email['email'];
            }
        }

        return null;
    }

    /**
     * Le profil Bitbucket ne contient pas l'adresse : Socialite lit l'adresse principale
     * confirmée.
     */
    private function bitbucketPrimaryEmail(AbstractProvider $provider, AccessToken $token): ?string
    {
        $request = $provider->getAuthenticatedRequest('GET', 'https://api.bitbucket.org/2.0/user/emails', $token);
        $emails = $provider->getParsedResponse($request);
        if (!\is_array($emails) || !\is_array($emails['values'] ?? null)) {
            return null;
        }
        foreach ($emails['values'] as $email) {
            if (\is_array($email) && 'email' === ($email['type'] ?? null) && ($email['is_primary'] ?? false) && ($email['is_confirmed'] ?? false) && \is_string($email['email'] ?? null)) {
                return $email['email'];
            }
        }

        return null;
    }
}
