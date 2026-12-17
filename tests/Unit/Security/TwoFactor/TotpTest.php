<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\TwoFactor;

use App\Entity\TwoFactorAuthentication;
use App\Security\TwoFactor\Totp;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /**
     * Vecteurs de la RFC 6238 (annexe B, SHA-1), réduits à 6 chiffres comme dans laragear.
     */
    public function testTheRfcVectors(): void
    {
        $auth = new TwoFactorAuthentication()->setSharedSecret('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');

        self::assertSame('287082', Totp::code($auth, 59));
        self::assertSame('081804', Totp::code($auth, 1111111109));
        self::assertSame('050471', Totp::code($auth, 1111111111));
        self::assertSame('005924', Totp::code($auth, 1234567890));
    }

    public function testAnOffsetGivesThePreviousPeriod(): void
    {
        $auth = new TwoFactorAuthentication()->setSharedSecret('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ');

        self::assertSame(Totp::code($auth, 1111111109), Totp::code($auth, 1111111139, -1));
        self::assertSame(1111111110, Totp::periodStart($auth, 1111111111));
        self::assertSame(1111111140, Totp::periodStart($auth, 1111111111, 1));
    }

    public function testARandomSecretIsBase32(): void
    {
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::randomSecret(20));
    }
}
