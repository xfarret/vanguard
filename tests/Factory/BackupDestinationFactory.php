<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\BackupDestination;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<BackupDestination>
 */
final class BackupDestinationFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return BackupDestination::class;
    }

    protected function defaults(): array
    {
        return [
            'user' => UserFactory::new(),
            'label' => self::faker()->words(2, true),
            'type' => 'custom_s3',
            's3AccessKey' => self::faker()->regexify('[A-Z0-9]{20}'),
            's3SecretKey' => self::faker()->regexify('[A-Za-z0-9]{40}'),
            's3BucketName' => 'vanguard-backups',
        ];
    }
}
