<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\NotificationStream;
use PHPUnit\Framework\TestCase;

/**
 * Préférences d'envoi de NotificationStream reprises du modèle Laravel
 * (Unit/Models/NotificationStreamTest).
 */
final class NotificationStreamTest extends TestCase
{
    public function testSuccessfulBackupNotificationsFollowTheirDate(): void
    {
        $stream = new NotificationStream();

        self::assertTrue($stream->setReceiveSuccessfulBackupNotifications(new \DateTimeImmutable())->hasSuccessfulBackupNotificationsEnabled());
        self::assertFalse($stream->setReceiveSuccessfulBackupNotifications(null)->hasSuccessfulBackupNotificationsEnabled());
    }

    public function testFailedBackupNotificationsFollowTheirDate(): void
    {
        $stream = new NotificationStream();

        self::assertTrue($stream->setReceiveFailedBackupNotifications(new \DateTimeImmutable())->hasFailedBackupNotificationsEnabled());
        self::assertFalse($stream->setReceiveFailedBackupNotifications(null)->hasFailedBackupNotificationsEnabled());
    }
}
