<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\BackupDestination;
use PHPUnit\Framework\TestCase;

/**
 * Accesseurs de BackupDestination repris du modèle Laravel (Unit/Models/BackupDestinationTest).
 */
final class BackupDestinationTest extends TestCase
{
    public function testTheTypeLabelNamesTheProvider(): void
    {
        $label = static fn (string $type): ?string => new BackupDestination()->setType($type)->getTypeLabel();

        self::assertSame('S3', $label(BackupDestination::TYPE_S3));
        self::assertSame('Custom S3', $label(BackupDestination::TYPE_CUSTOM_S3));
        self::assertSame('DigitalOcean Spaces', $label(BackupDestination::TYPE_DO_SPACES));
        self::assertSame('SFTP', $label(BackupDestination::TYPE_SFTP));
        self::assertSame('Local', $label(BackupDestination::TYPE_LOCAL));
        self::assertNull($label('ftp'));
    }
}
