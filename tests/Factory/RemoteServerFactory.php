<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\RemoteServer;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<RemoteServer>
 */
final class RemoteServerFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return RemoteServer::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'label' => self::faker()->words(2, true),
            'ipAddress' => self::faker()->ipv4(),
            'username' => 'vanguard',
        ];
    }
}
