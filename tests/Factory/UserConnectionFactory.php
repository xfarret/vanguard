<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\UserConnection;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<UserConnection>
 */
final class UserConnectionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return UserConnection::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'providerName' => 'github',
            'providerUserId' => (string) self::faker()->numberBetween(1000, 999999),
            'accessToken' => self::faker()->sha1(),
            'refreshToken' => self::faker()->sha1(),
        ];
    }
}
