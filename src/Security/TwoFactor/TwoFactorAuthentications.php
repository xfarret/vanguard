<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Manager\TwoFactorAuthenticationManager;
use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Lit et modifie la ligne two_factor_authentications d'un utilisateur, dans le format de
 * laragear/two-factor : secret Base32, codes de secours en JSON chiffré
 * ([{"code": "…", "used_at": null}]).
 */
final readonly class TwoFactorAuthentications
{
    private const int RECOVERY_CODES = 10;
    private const int RECOVERY_CODE_LENGTH = 8;
    private const int SECRET_LENGTH = 20;
    private const string RECOVERY_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    public function __construct(
        private TwoFactorAuthenticationManager $twoFactorAuthenticationManager,
        private LockFactory $lockFactory,
        private ClockInterface $clock,
    ) {
    }

    public function find(User $user): ?TwoFactorAuthentication
    {
        return $this->twoFactorAuthenticationManager->findForUser($user);
    }

    public function isEnabled(User $user): bool
    {
        return $this->find($user)?->getEnabledAt() instanceof \DateTimeImmutable;
    }

    /**
     * Code TOTP de l'application, refusé s'il a déjà servi. Comme laragear, la fenêtre ne
     * s'ouvre que vers les périodes passées.
     */
    public function validateCode(User $user, string $code): bool
    {
        $auth = $this->find($user);
        if (!$auth?->getEnabledAt() instanceof \DateTimeImmutable) {
            return false;
        }

        $now = $this->clock->now()->getTimestamp();
        for ($offset = 0; $offset <= $auth->getWindow(); ++$offset) {
            if (hash_equals(Totp::code($auth, $now, -$offset), $code)) {
                return $this->claimCode($auth, $code, $now);
            }
        }

        return false;
    }

    /**
     * Code de l'application pendant l'activation, quand la ligne n'est pas encore activée
     * (confirmTwoFactorAuth() de laragear). Active la 2FA et crée les codes de secours.
     */
    public function confirm(User $user, string $code): bool
    {
        $auth = $this->find($user);
        if (!$auth instanceof \App\Entity\TwoFactorAuthentication || $auth->getEnabledAt() instanceof \DateTimeImmutable) {
            return false;
        }

        $now = $this->clock->now()->getTimestamp();
        for ($offset = 0; $offset <= $auth->getWindow(); ++$offset) {
            if (hash_equals(Totp::code($auth, $now, -$offset), $code) && $this->claimCode($auth, $code, $now)) {
                $this->enable($user);

                return true;
            }
        }

        return false;
    }

    /**
     * URI otpauth:// du secret, pour le QR code (toUri() de laragear).
     */
    public static function uri(TwoFactorAuthentication $auth): string
    {
        $label = $auth->getLabel();
        $query = http_build_query([
            'issuer' => explode(':', $label, 2)[0],
            'label' => $label,
            'secret' => $auth->getSharedSecret(),
            'algorithm' => strtoupper($auth->getAlgorithm()),
            'digits' => $auth->getDigits(),
        ], '', '&', \PHP_QUERY_RFC3986);

        return 'otpauth://totp/'.rawurlencode($label).'?'.$query;
    }

    /**
     * @return list<array{code: string, used_at: string|null}>
     */
    public function recoveryCodes(User $user): array
    {
        $auth = $this->find($user);

        return $auth instanceof \App\Entity\TwoFactorAuthentication ? self::decodeRecoveryCodes($auth) : [];
    }

    /**
     * Marque un code de secours comme utilisé. La ligne est verrouillée : deux requêtes ne
     * peuvent pas consommer le même code.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $auth = $this->find($user);
        if (!$auth?->getEnabledAt() instanceof \DateTimeImmutable) {
            return false;
        }

        return $this->twoFactorAuthenticationManager->updateLocked($auth, function (TwoFactorAuthentication $auth) use ($code): bool {
            $codes = self::decodeRecoveryCodes($auth);
            foreach ($codes as $index => $recoveryCode) {
                if ($recoveryCode['code'] === $code && null === $recoveryCode['used_at']) {
                    $codes[$index]['used_at'] = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
                    $auth->setRecoveryCodes(json_encode($codes, \JSON_THROW_ON_ERROR));

                    return true;
                }
            }

            return false;
        });
    }

    public function recoveryCodeCount(User $user): int
    {
        $auth = $this->find($user);

        return $auth instanceof \App\Entity\TwoFactorAuthentication ? \count(self::decodeRecoveryCodes($auth)) : 0;
    }

    public function unusedRecoveryCodeCount(User $user): int
    {
        $auth = $this->find($user);

        return $auth instanceof \App\Entity\TwoFactorAuthentication ? \count(array_filter(self::decodeRecoveryCodes($auth), static fn (array $code): bool => null === $code['used_at'])) : 0;
    }

    /**
     * Crée ou réinitialise la ligne avec un nouveau secret, non activée (createTwoFactorAuth()).
     */
    public function create(User $user, string $label): TwoFactorAuthentication
    {
        $auth = $this->find($user) ?? new TwoFactorAuthentication()
            ->setAuthenticatableType(User::MORPH_CLASS)
            ->setAuthenticatableId((int) $user->getId());
        $auth->setLabel($label)
            ->setSharedSecret(Totp::randomSecret(self::SECRET_LENGTH))
            ->setEnabledAt(null)
            ->setRecoveryCodes(null)
            ->setRecoveryCodesGeneratedAt(null)
            ->setSafeDevices(null)
            ->setDigits(6)
            ->setSeconds(30)
            ->setWindow(0)
            ->setAlgorithm('sha1');
        $this->twoFactorAuthenticationManager->save($auth);

        return $auth;
    }

    public function enable(User $user): void
    {
        $auth = $this->find($user) ?? throw new \LogicException('Two-factor authentication has not been created for this user.');
        $auth->setEnabledAt($this->clock->now());
        $this->generateRecoveryCodes($user);
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(User $user): array
    {
        $auth = $this->find($user) ?? throw new \LogicException('Two-factor authentication has not been created for this user.');
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; ++$i) {
            $code = '';
            for ($j = 0; $j < self::RECOVERY_CODE_LENGTH; ++$j) {
                $code .= self::RECOVERY_ALPHABET[random_int(0, \strlen(self::RECOVERY_ALPHABET) - 1)];
            }
            $codes[] = $code;
        }
        $auth->setRecoveryCodes(json_encode(array_map(static fn (string $code): array => ['code' => $code, 'used_at' => null], $codes), \JSON_THROW_ON_ERROR))
            ->setRecoveryCodesGeneratedAt($this->clock->now());
        $this->twoFactorAuthenticationManager->flush();

        return $codes;
    }

    /**
     * Comme laragear, la désactivation supprime la ligne.
     */
    public function disable(User $user): void
    {
        $auth = $this->find($user);
        if ($auth instanceof \App\Entity\TwoFactorAuthentication) {
            $this->twoFactorAuthenticationManager->remove($auth);
        }
    }

    /**
     * @return list<array{code: string, used_at: string|null}>
     */
    private static function decodeRecoveryCodes(TwoFactorAuthentication $auth): array
    {
        $json = $auth->getRecoveryCodes();
        if (null === $json || '' === $json) {
            return [];
        }

        /** @var list<array{code: string, used_at: string|null}> */
        return array_values(json_decode($json, true, flags: \JSON_THROW_ON_ERROR));
    }

    /**
     * Un code ne sert qu'une fois tant qu'il est valable. Le verrou expire avec le code.
     */
    private function claimCode(TwoFactorAuthentication $auth, string $code, int $now): bool
    {
        $expiresAt = Totp::periodStart($auth, $now, $auth->getWindow() + 1);
        if ($expiresAt <= $now) {
            return true;
        }

        return $this->lockFactory
            ->createLock('2fa.code|'.$auth->getId().'|'.$code, $expiresAt - $now, false)
            ->acquire();
    }
}
