<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<TwoFactorAuthentication>
 */
final class TwoFactorAuthenticationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return TwoFactorAuthentication::class;
    }

    protected function defaults(): array
    {
        return [
            'authenticatableType' => User::MORPH_CLASS,
            'authenticatableId' => 1,
            'sharedSecret' => self::faker()->regexify('[A-Z2-7]{32}'),
            'label' => 'Vanguard',
        ];
    }
}
