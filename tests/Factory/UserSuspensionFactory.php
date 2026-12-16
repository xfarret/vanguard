<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\UserSuspension;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<UserSuspension>
 */
final class UserSuspensionFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return UserSuspension::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'suspendedAt' => new \DateTimeImmutable('-1 day'),
        ];
    }
}
