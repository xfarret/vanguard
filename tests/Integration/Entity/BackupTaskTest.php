<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\BackupTask;
use App\Entity\Script;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\ScriptFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\UuidV7;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class BackupTaskTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testAWebhookTokenIsGeneratedOnCreation(): void
    {
        $task = BackupTaskFactory::createOne();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', (string) $task->getWebhookToken());
        self::assertNotSame($task->getWebhookToken(), BackupTaskFactory::createOne()->getWebhookToken());
    }

    public function testEachTaskGetsItsOwnWebhookToken(): void
    {
        $tokens = array_map(static fn (BackupTask $task): ?string => $task->getWebhookToken(), BackupTaskFactory::createMany(5));

        self::assertCount(5, array_unique($tokens));
    }

    public function testATaskIsPausedOnceItHasAPauseDate(): void
    {
        self::assertFalse(new BackupTask()->isPaused());
        self::assertTrue(new BackupTask()->setPausedAt(new \DateTimeImmutable())->isPaused());
    }

    public function testAnExistingWebhookTokenIsKept(): void
    {
        $task = BackupTaskFactory::createOne(['webhookToken' => str_repeat('a', 64)]);

        self::assertSame(str_repeat('a', 64), $task->getWebhookToken());
    }

    public function testTimestampsAreSet(): void
    {
        $task = BackupTaskFactory::createOne();

        self::assertNotNull($task->getCreatedAt());
        self::assertEquals($task->getCreatedAt(), $task->getUpdatedAt());
    }

    public function testAWeeklyTaskRunsOnTheDayOfItsCreation(): void
    {
        // Un jeudi.
        self::mockTime(new \DateTimeImmutable('2026-12-17 20:00:00', new \DateTimeZone('UTC')));

        self::assertSame(4, BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY])->getWeeklyDay());
        self::assertSame(1, BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY, 'weeklyDay' => 1])->getWeeklyDay());
        self::assertNull(BackupTaskFactory::createOne()->getWeeklyDay());
    }

    public function testScriptsAreSplitByType(): void
    {
        $pre = ScriptFactory::createOne(['type' => Script::TYPE_PRESCRIPT]);
        $post = ScriptFactory::createOne(['type' => Script::TYPE_POSTSCRIPT]);
        $task = BackupTaskFactory::createOne();
        $task->addScript($pre)->addScript($post);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame([$pre], $task->getPrebackupScripts());
        self::assertSame([$post], $task->getPostbackupScripts());
        self::assertInstanceOf(UuidV7::class, $pre->getId(), 'Laravel génère des UUID ordonnés, Symfony des UUID v7');
    }

    public function testNotificationStreamsAreLinkedThroughTheTimestampedPivot(): void
    {
        $stream = NotificationStreamFactory::createOne();
        $task = BackupTaskFactory::createOne();
        $task->addNotificationStream($stream)->addNotificationStream($stream);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        $em->clear();

        $reloaded = $em->find(BackupTask::class, $task->getId());
        self::assertNotNull($reloaded);
        self::assertCount(1, $reloaded->getNotificationStreams());
        self::assertSame($stream->getId(), $reloaded->getNotificationStreams()[0]->getId());

        $row = $em->getConnection()->fetchAssociative('SELECT created_at, updated_at FROM backup_task_notification_streams');
        self::assertIsArray($row);
        self::assertNotNull($row['created_at']);
    }
}
