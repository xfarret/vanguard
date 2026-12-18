<?php

declare(strict_types=1);

namespace App\Security\OAuth;

use App\Manager\UserManager;
use App\Manager\UserConnectionManager;
use App\Entity\User;
use App\Entity\UserConnection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lie un compte OAuth à un utilisateur (ConnectionsController de Laravel).
 */
final readonly class OAuthAccounts
{
    private const array API_URLS = [
        'github' => 'https://api.github.com/user',
        'gitlab' => 'https://gitlab.com/api/v4/user',
        'bitbucket' => 'https://api.bitbucket.org/2.0/user',
    ];

    public function __construct(
        private UserConnectionManager $userConnectionManager,
        private UserManager $userManager,
        private RequestStack $requestStack,
        private OAuthProviders $providers,
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Utilisateur à connecter : celui du compte déjà lié, sinon celui qui a la même adresse
     * (le compte est alors lié), sinon un nouvel utilisateur.
     *
     * @return array{User, TranslatableMessage|null} l'utilisateur et le message à afficher
     */
    public function userFor(OAuthProfile $profile): array
    {
        $linked = $this->linkedUser($profile);
        if ($linked instanceof User) {
            return [$linked, null];
        }

        $name = ucfirst($profile->provider);
        $user = null === $profile->email ? null : $this->userManager->findOneByEmail($profile->email);
        if ($user instanceof User) {
            $this->link($user, $profile);

            return [$user, new TranslatableMessage('{provider} account successfully linked and authenticated.', ['provider' => $name])];
        }

        if (null === $profile->email) {
            throw new \UnexpectedValueException(\sprintf('The %s profile has no verified email address.', $name));
        }
        $ip = $this->requestStack->getMainRequest()?->getClientIp();
        $user = new User()
            // Socialite ne donnait que le nom : un profil sans nom échouait dans Laravel.
            ->setName($profile->name ?? $profile->email)
            ->setEmail($profile->email)
            ->setRegistrationIp($ip);
        $this->userManager->persist($user);
        $this->link($user, $profile);

        return [$user, new TranslatableMessage('Account created and authenticated via {provider}.', ['provider' => $name])];
    }

    public function linkedUser(OAuthProfile $profile): ?User
    {
        return $this->userConnectionManager->findOneByProvider($profile->provider, $profile->id)?->getUser();
    }

    public function link(User $user, OAuthProfile $profile): void
    {
        $connection = new UserConnection()
            ->setUser($user)
            ->setProviderName($profile->provider)
            ->setProviderUserId($profile->id)
            ->setProviderEmail($profile->email)
            ->setAccessToken($profile->accessToken)
            ->setRefreshToken($profile->refreshToken)
            ->setTokenExpiresAt($profile->tokenExpiresAt)
            ->setScopes($profile->scopes);
        $this->userConnectionManager->save($connection);
    }

    /**
     * @return list<string>
     */
    public function connectedProviders(User $user): array
    {
        return array_map(static fn (UserConnection $connection): string => $connection->getProviderName(), $this->userConnectionManager->findForUser($user));
    }

    public function hasRefreshToken(User $user, string $provider): bool
    {
        $refreshToken = $this->userConnectionManager->findOneForUser($user, $provider)?->getRefreshToken();

        return null !== $refreshToken && '' !== $refreshToken;
    }

    /**
     * @return bool false si aucun compte de ce fournisseur n'est lié
     */
    public function unlink(User $user, string $provider): bool
    {
        $connection = $this->userConnectionManager->findOneForUser($user, $provider);
        if (!$connection instanceof \App\Entity\UserConnection) {
            return false;
        }

        $this->userConnectionManager->remove($connection);
        $this->cache->delete(self::cacheKey($user, $provider));

        return true;
    }

    /**
     * Remplace le jeton du compte lié par un nouveau.
     *
     * @return bool false sans jeton de rafraîchissement
     *
     * @throws \Exception si le fournisseur refuse le jeton
     */
    public function refresh(User $user, string $provider): bool
    {
        $connection = $this->userConnectionManager->findOneForUser($user, $provider);
        $refreshToken = $connection?->getRefreshToken();
        if (!$connection instanceof \App\Entity\UserConnection || null === $refreshToken || '' === $refreshToken) {
            return false;
        }

        $token = $this->providers->refreshToken($provider, $refreshToken);
        $expires = $token->getExpires();
        $connection
            ->setAccessToken($token->getToken())
            ->setRefreshToken($token->getRefreshToken())
            ->setTokenExpiresAt(null === $expires ? null : new \DateTimeImmutable('@'.$expires));
        $this->userConnectionManager->flush();
        $this->cache->delete(self::cacheKey($user, $provider));

        return true;
    }

    /**
     * Nom, lien et avatar du compte lié, lus sur l'API du fournisseur et gardés 15 minutes
     * (contactProvider() de Laravel). Les valeurs sont nulles si l'appel échoue.
     *
     * @return array{username: string|null, link: string|null, avatar_url: string|null}|null null sans compte lié
     */
    public function accountDetails(User $user, string $provider): ?array
    {
        $accessToken = $this->userConnectionManager->findOneForUser($user, $provider)?->getAccessToken();
        if (null === $accessToken || '' === $accessToken || !isset(self::API_URLS[$provider])) {
            return null;
        }

        return $this->cache->get(self::cacheKey($user, $provider), function (ItemInterface $item) use ($provider, $accessToken): array {
            $item->expiresAfter(900);

            try {
                $data = $this->httpClient->request('GET', self::API_URLS[$provider], ['auth_bearer' => $accessToken])->toArray();
            } catch (ExceptionInterface $exception) {
                $this->logger->error(\sprintf('Error retrieving data from %s.', $provider), ['exception' => $exception]);

                return ['username' => null, 'link' => null, 'avatar_url' => null];
            }

            return match ($provider) {
                'github' => ['username' => self::string($data['login'] ?? null), 'link' => self::string($data['html_url'] ?? null), 'avatar_url' => self::string($data['avatar_url'] ?? null)],
                'gitlab' => ['username' => self::string($data['username'] ?? null), 'link' => self::string($data['web_url'] ?? null), 'avatar_url' => self::string($data['avatar_url'] ?? null)],
                default => [
                    'username' => self::string($data['username'] ?? $data['display_name'] ?? null),
                    'link' => self::string(self::path($data, 'links', 'html', 'href')),
                    'avatar_url' => self::string(self::path($data, 'links', 'avatar', 'href')),
                ],
            };
        });
    }

    private static function cacheKey(User $user, string $provider): string
    {
        return \sprintf('provider_data.%s.user.%d', $provider, $user->getId());
    }

    private static function string(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    /**
     * @param array<mixed> $data
     */
    private static function path(array $data, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!\is_array($data[$key] ?? null)) {
                return $data[$key] ?? null;
            }
            $data = $data[$key];
        }

        return $data;
    }
}
