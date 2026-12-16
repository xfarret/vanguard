<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\BackupTaskLog;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<BackupTaskLog>
 */
final class BackupTaskLogFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return BackupTaskLog::class;
    }

    protected function defaults(): array
    {
        return [
            'backupTask' => BackupTaskFactory::new(),
            'output' => self::faker()->sentence(),
        ];
    }
}
