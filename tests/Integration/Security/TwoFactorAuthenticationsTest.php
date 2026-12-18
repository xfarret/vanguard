<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Security\TwoFactor\TwoFactorAuthentications;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Codes de secours restants et utilisés (backupCodesRemainingCount() et
 * backupCodesUsedCount() de Unit/Models/UserTest).
 */
final class TwoFactorAuthenticationsTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testTenUnusedCodesAreGeneratedWhenTwoFactorIsEnabled(): void
    {
        $user = UserFactory::createOne();
        $twoFactor = self::getContainer()->get(TwoFactorAuthentications::class);
        $twoFactor->create($user, 'Vanguard');
        $twoFactor->enable($user);

        self::assertSame(10, $twoFactor->recoveryCodeCount($user));
        self::assertSame(10, $twoFactor->unusedRecoveryCodeCount($user));

        self::assertTrue($twoFactor->useRecoveryCode($user, $twoFactor->recoveryCodes($user)[0]['code']));
        self::assertSame(9, $twoFactor->unusedRecoveryCodeCount($user));
        self::assertSame(10, $twoFactor->recoveryCodeCount($user));
    }
}
