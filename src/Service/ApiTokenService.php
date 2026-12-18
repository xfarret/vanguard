<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Mail\EmailFactory;
use App\Manager\PersonalAccessTokenManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;

readonly class ApiTokenService
{
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public function __construct(
        private PersonalAccessTokenManager $personalAccessTokenManager,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Jeton de l'application mobile, avec toutes les permissions. Prévient l'utilisateur
     * par mail.
     *
     * @return string le jeton en clair, « id|secret »
     */
    public function createMobileToken(User $user, string $deviceName): string
    {
        $secret = self::secret();
        $token = new PersonalAccessToken()
            ->setTokenableType(User::MORPH_CLASS)
            ->setTokenableId((int) $user->getId())
            ->setName($deviceName)
            ->setToken(hash('sha256', $secret))
            ->setAbilities('["*"]')
            ->setMobileAt($this->clock->now());
        $this->personalAccessTokenManager->save($token);

        $this->mailer->send($this->emailFactory->deviceLogin($user));

        return $token->getId().'|'.$secret;
    }

    /**
     * Jeton créé depuis le profil (createToken() de Sanctum).
     *
     * @param list<string> $abilities
     *
     * @return string le secret en clair, sans l'identifiant, comme la page de Laravel l'affiche
     */
    public function createToken(User $user, string $name, array $abilities, ?\DateTimeImmutable $expiresAt): string
    {
        $secret = self::secret();
        $token = new PersonalAccessToken()
            ->setTokenableType(User::MORPH_CLASS)
            ->setTokenableId((int) $user->getId())
            ->setName($name)
            ->setToken(hash('sha256', $secret))
            ->setAbilities(json_encode($abilities, \JSON_THROW_ON_ERROR))
            ->setExpiresAt($expiresAt);
        $this->personalAccessTokenManager->save($token);

        return $secret;
    }

    /**
     * Date d'expiration d'une option du formulaire ; null pour « never ».
     */
    public function expirationDate(string $option, ?string $customDate): ?\DateTimeImmutable
    {
        $now = $this->clock->now();

        return match ($option) {
            '1_month' => $now->modify('+1 month'),
            '6_months' => $now->modify('+6 months'),
            '1_year' => $now->modify('+1 year'),
            'custom' => null !== $customDate && '' !== $customDate ? new \DateTimeImmutable($customDate, $now->getTimezone()) : null,
            default => null,
        };
    }

    /**
     * @return list<PersonalAccessToken>
     */
    public function tokensFor(User $user): array
    {
        return $this->personalAccessTokenManager->findForUser($user);
    }

    public function findToken(User $user, int $id): ?PersonalAccessToken
    {
        return $this->personalAccessTokenManager->findOneForUser($user, $id);
    }

    public function revoke(User $user, int $id): void
    {
        $token = $this->findToken($user, $id);
        if ($token instanceof \App\Entity\PersonalAccessToken) {
            $this->personalAccessTokenManager->remove($token);
        }
    }

    /**
     * « active », « expiring-soon » (7 jours ou moins) ou « expired », pour la couleur du badge.
     */
    public function expirationStatus(PersonalAccessToken $token): string
    {
        $expiresAt = $token->getExpiresAt();
        $now = $this->clock->now();
        if (!$expiresAt instanceof \DateTimeImmutable) {
            return 'active';
        }
        if ($expiresAt < $now) {
            return 'expired';
        }

        return $expiresAt->getTimestamp() - $now->getTimestamp() < 8 * 86400 ? 'expiring-soon' : 'active';
    }

    /**
     * Jeton valable et son titulaire, ou null. Note la date d'utilisation du jeton.
     *
     * @return array{token: PersonalAccessToken, user: User}|null
     */
    public function authenticate(#[\SensitiveParameter] string $plainTextToken): ?array
    {
        $token = $this->personalAccessTokenManager->findByPlainTextToken($plainTextToken);
        $user = $token instanceof \App\Entity\PersonalAccessToken ? $this->personalAccessTokenManager->owner($token) : null;
        $now = $this->clock->now();
        if (!$token instanceof \App\Entity\PersonalAccessToken || !$user instanceof \App\Entity\User || ($token->getExpiresAt() ?? $now) < $now) {
            return null;
        }

        $token->setLastUsedAt($now);
        $this->personalAccessTokenManager->flush();

        return ['token' => $token, 'user' => $user];
    }

    /**
     * Prévient le titulaire de chaque jeton qui expire dans les 3 jours.
     *
     * @return int nombre de jetons concernés
     */
    public function notifyExpiringTokens(): int
    {
        $tokens = $this->personalAccessTokenManager->findNeedingNotification();
        foreach ($tokens as $token) {
            $user = $this->personalAccessTokenManager->owner($token);
            if (!$user instanceof \App\Entity\User || '' === $user->getEmail()) {
                continue;
            }
            $this->mailer->send($this->emailFactory->tokenExpiringSoon($user, $token, $this->clock->now()));
            $token->setLastNotificationSentAt($this->clock->now());
            $this->personalAccessTokenManager->flush();
        }

        return \count($tokens);
    }

    /**
     * @return int nombre de jetons supprimés
     */
    public function pruneExpired(int $hours): int
    {
        return $this->personalAccessTokenManager->deleteExpiredBefore($hours);
    }

    /**
     * Même forme que les jetons de Sanctum : 40 caractères puis leur CRC32.
     */
    private static function secret(): string
    {
        $secret = '';
        for ($i = 0; $i < 40; ++$i) {
            $secret .= self::ALPHABET[random_int(0, 61)];
        }

        return $secret.hash('crc32b', $secret);
    }
}
