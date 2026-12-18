<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Model;

use App\BackupEngine\Model\DestinationSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * BackupDestinationTest de Laravel : isS3Connection().
 */
final class DestinationSettingsTest extends TestCase
{
    #[DataProvider('types')]
    public function testS3ProvidersAreS3Destinations(string $type, bool $isS3): void
    {
        self::assertSame($isS3, new DestinationSettings($type, 'Destination')->isS3());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function types(): iterable
    {
        yield 'AWS S3' => [DestinationSettings::TYPE_S3, true];
        yield 'S3 compatible' => [DestinationSettings::TYPE_CUSTOM_S3, true];
        yield 'DigitalOcean Spaces' => [DestinationSettings::TYPE_DO_SPACES, true];
        yield 'SFTP' => [DestinationSettings::TYPE_SFTP, false];
        yield 'local' => [DestinationSettings::TYPE_LOCAL, false];
    }
}
