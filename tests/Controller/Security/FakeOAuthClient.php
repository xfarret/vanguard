<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use KnpU\OAuth2ClientBundle\Exception\InvalidStateException;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Token\AccessToken;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Client OAuth sans réseau : il rend le compte donné, ou un état invalide.
 */
final class FakeOAuthClient implements OAuth2ClientInterface
{
    /** @var array<mixed> */
    public array $requestedScopes = [];

    public function __construct(
        private readonly ?ResourceOwnerInterface $owner,
    ) {
    }

    public function setAsStateless(): void
    {
    }

    /**
     * @param array<mixed> $scopes
     * @param array<mixed> $options
     */
    public function redirect(array $scopes, array $options): RedirectResponse
    {
        $this->requestedScopes = $scopes;

        return new RedirectResponse('https://provider.example.com/authorize');
    }

    /**
     * @param array<mixed> $options
     */
    public function getAccessToken(array $options = []): AccessToken
    {
        if (!$this->owner instanceof \League\OAuth2\Client\Provider\ResourceOwnerInterface) {
            throw new InvalidStateException('Invalid state');
        }

        return new AccessToken(['access_token' => 'mock-access-token', 'refresh_token' => 'mock-refresh-token', 'expires_in' => 3600, 'scope' => 'user:email']);
    }

    public function fetchUserFromToken(AccessToken $accessToken): ResourceOwnerInterface
    {
        return $this->owner ?? throw new \LogicException('No account.');
    }

    public function fetchUser(): ResourceOwnerInterface
    {
        return $this->fetchUserFromToken($this->getAccessToken());
    }

    public function getOAuth2Provider(): never
    {
        throw new \LogicException('Not used by the tests.');
    }
}
