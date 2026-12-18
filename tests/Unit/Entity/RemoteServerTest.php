<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\RemoteServer;
use PHPUnit\Framework\TestCase;

/**
 * Accesseurs de RemoteServer repris du modèle Laravel (Unit/Models/RemoteServerTest).
 */
final class RemoteServerTest extends TestCase
{
    public function testTheDatabaseUsernameIsTrimmedAndNullWhenBlank(): void
    {
        self::assertSame('backup_user', new RemoteServer()->setDatabaseUsername('backup_user')->getDatabaseUsername());
        self::assertSame('backup_user', new RemoteServer()->setDatabaseUsername(' backup_user ')->getDatabaseUsername());
        self::assertNull(new RemoteServer()->setDatabaseUsername(null)->getDatabaseUsername());
        self::assertNull(new RemoteServer()->setDatabaseUsername('  ')->getDatabaseUsername());
    }
}
