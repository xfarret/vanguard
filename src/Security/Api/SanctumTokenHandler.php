<?php

declare(strict_types=1);

namespace App\Security\Api;

use App\Service\ApiTokenService;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Lit les jetons de Sanctum dans personal_access_tokens : les jetons déjà donnés aux
 * clients restent valables. Comme Sanctum, un jeton expiré est refusé et la date de
 * dernière utilisation est mise à jour.
 */
final readonly class SanctumTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ApiTokenService $apiTokenService,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $authenticated = $this->apiTokenService->authenticate($accessToken) ?? throw new BadCredentialsException('Invalid credentials.');
        ['token' => $token, 'user' => $user] = $authenticated;

        return new UserBadge($user->getUserIdentifier(), static fn () => $user, ['scope' => TokenAbilities::scopes($token->getAbilities())]);
    }
}
