<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\NotificationStream;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<NotificationStream>
 */
final class NotificationStreamFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return NotificationStream::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'label' => self::faker()->words(2, true),
            'type' => NotificationStream::TYPE_EMAIL,
            'value' => self::faker()->safeEmail(),
        ];
    }
}
