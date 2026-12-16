<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\BackupTask;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<BackupTask>
 */
final class BackupTaskFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return BackupTask::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'backupDestination' => BackupDestinationFactory::new(),
            'remoteServer' => RemoteServerFactory::new(),
            'label' => self::faker()->words(3, true),
            'sourcePath' => '/var/www',
            'frequency' => BackupTask::FREQUENCY_DAILY,
            'timeToRunAt' => '02:00',
        ];
    }
}
