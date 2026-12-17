<?php

declare(strict_types=1);

namespace App\Security\OAuth;

/**
 * Compte chez un fournisseur OAuth, après l'échange du code (SocialiteUser dans Laravel).
 */
final readonly class OAuthProfile
{
    /**
     * @param list<string>|null $scopes
     */
    public function __construct(
        public string $provider,
        public string $id,
        public ?string $email,
        public ?string $name,
        public ?string $accessToken = null,
        public ?string $refreshToken = null,
        public ?\DateTimeImmutable $tokenExpiresAt = null,
        public ?array $scopes = null,
    ) {
    }
}
