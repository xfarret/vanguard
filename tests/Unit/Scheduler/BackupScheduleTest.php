<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scheduler;

use App\Message\RunDueBackupTasks;
use App\Scheduler\BackupSchedule;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;

final class BackupScheduleTest extends TestCase
{
    public function testItSendsTheScheduledMinuteEveryMinute(): void
    {
        $messages = new BackupSchedule()->getSchedule()->getRecurringMessages();
        self::assertCount(1, $messages);
        $recurring = array_values($messages)[0];
        self::assertSame('* * * * *', (string) $recurring->getTrigger());

        $minute = new \DateTimeImmutable('2026-12-16 02:30:00 UTC');
        $produced = iterator_to_array($recurring->getMessages(new MessageContext('backups', 'id', $recurring->getTrigger(), $minute)));

        self::assertEquals([new RunDueBackupTasks($minute)], $produced);
        self::assertEquals(new \DateTimeImmutable('2026-12-16 02:31:00 UTC'), $recurring->getTrigger()->getNextRunDate($minute));
    }
}
