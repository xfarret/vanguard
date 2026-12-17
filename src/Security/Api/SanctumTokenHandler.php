<?php

declare(strict_types=1);

namespace App\Security\Api;

use App\Repository\PersonalAccessTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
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
        private PersonalAccessTokenRepository $tokens,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->findByPlainTextToken($accessToken);
        $user = $token instanceof \App\Entity\PersonalAccessToken ? $this->tokens->owner($token) : null;
        $now = $this->clock->now();
        if (!$token instanceof \App\Entity\PersonalAccessToken || !$user instanceof \App\Entity\User || ($token->getExpiresAt() ?? $now) < $now) {
            throw new BadCredentialsException('Invalid credentials.');
        }

        $token->setLastUsedAt($now);
        $this->entityManager->flush();

        return new UserBadge($user->getUserIdentifier(), static fn (): \App\Entity\User => $user, ['scope' => TokenAbilities::scopes($token->getAbilities())]);
    }
}
