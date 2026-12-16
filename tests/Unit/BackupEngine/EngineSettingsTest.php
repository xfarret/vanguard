<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine;

use App\BackupEngine\EngineSettings;
use PHPUnit\Framework\TestCase;

/**
 * Tests Laravel : BackupConstantsTest et BackupJobTimeoutTest (configuration).
 */
final class EngineSettingsTest extends TestCase
{
    public function testItKeepsTheValuesOfLaravel(): void
    {
        $settings = new EngineSettings();

        self::assertSame(120, $settings->sshCommandTimeout);
        self::assertSame(1800, $settings->longCommandTimeout);
        self::assertSame(50 * 1024 * 1024 * 1024, $settings->fileSizeLimit);
        self::assertSame(3, $settings->zipRetryAttempts);
        self::assertSame(5, $settings->retryDelaySeconds);
        self::assertSame('UTC', $settings->fileNameTimezone);
    }

    public function testTheJobTimeoutIsAtLeastOneMinute(): void
    {
        self::assertSame(60, new EngineSettings(longCommandTimeout: 10)->longCommandTimeout);
    }
}
