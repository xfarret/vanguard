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
        $secret = '';
        for ($i = 0; $i < 40; ++$i) {
            $secret .= self::ALPHABET[random_int(0, 61)];
        }
        // Même forme que les jetons de Sanctum : 40 caractères puis leur CRC32.
        $secret .= hash('crc32b', $secret);
        $token = new PersonalAccessToken()
            ->setTokenableType(User::MORPH_CLASS)
            ->setTokenableId((int) $user->getId())
            ->setName($deviceName)
            ->setToken(hash('sha256', $secret))
            ->setAbilities('["*"]')
            ->setMobileAt($this->clock->now());
        $this->personalAccessTokenManager->save($token);

        $this->mailer->send(EmailFactory::deviceLogin($user));

        return $token->getId().'|'.$secret;
    }

    /**
     * Jeton valable et son titulaire, ou null. Note la date d'utilisation du jeton.
     *
     * @return array{token: PersonalAccessToken, user: User}|null
     */
    public function authenticate(#[\SensitiveParameter] string $plainTextToken): ?array
    {
        $token = $this->personalAccessTokenManager->findByPlainTextToken($plainTextToken);
        $user = null !== $token ? $this->personalAccessTokenManager->owner($token) : null;
        $now = $this->clock->now();
        if (null === $token || null === $user || ($token->getExpiresAt() ?? $now) < $now) {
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
            if (null === $user || '' === $user->getEmail()) {
                continue;
            }
            $this->mailer->send(EmailFactory::tokenExpiringSoon($user, $token, $this->clock->now()));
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
}
