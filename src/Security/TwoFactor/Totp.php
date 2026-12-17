<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\TwoFactorAuthentication;
use ParagonIE\ConstantTime\Base32;

/**
 * Codes TOTP (RFC 6238) calculés comme laragear/two-factor (HandlesCodes).
 */
final class Totp
{
    public static function code(TwoFactorAuthentication $auth, int $timestamp, int $offset = 0): string
    {
        $period = intdiv(self::periodStart($auth, $timestamp, $offset), $auth->getSeconds());
        $hmac = hash_hmac($auth->getAlgorithm(), pack('N*', 0).pack('N*', $period), Base32::decodeUpper($auth->getSharedSecret()), true);
        $start = \ord($hmac[\strlen($hmac) - 1]) & 0xF;
        $number = (
            ((\ord($hmac[$start]) & 0x7F) << 24)
            | ((\ord($hmac[$start + 1]) & 0xFF) << 16)
            | ((\ord($hmac[$start + 2]) & 0xFF) << 8)
            | (\ord($hmac[$start + 3]) & 0xFF)
        ) % (10 ** $auth->getDigits());

        return str_pad((string) $number, $auth->getDigits(), '0', \STR_PAD_LEFT);
    }

    /**
     * Début de la période qui contient $timestamp, décalée de $offset périodes.
     */
    public static function periodStart(TwoFactorAuthentication $auth, int $timestamp, int $offset = 0): int
    {
        return (int) (($timestamp / $auth->getSeconds()) + $offset) * $auth->getSeconds();
    }

    /**
     * @param positive-int $bytes
     */
    public static function randomSecret(int $bytes): string
    {
        return Base32::encodeUpper(random_bytes($bytes));
    }
}
