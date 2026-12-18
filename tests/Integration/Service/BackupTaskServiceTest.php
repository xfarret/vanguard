<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Service\BackupTaskService;
use App\Tests\Factory\BackupTaskFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * refreshWebhookToken() de BackupTask dans Laravel.
 */
final class BackupTaskServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testANewWebhookTokenReplacesTheOldOne(): void
    {
        $shared = str_repeat('a', 64);
        $task = BackupTaskFactory::createOne(['webhookToken' => $shared]);
        $other = BackupTaskFactory::createOne(['webhookToken' => $shared]);

        self::getContainer()->get(BackupTaskService::class)->regenerateWebhookToken($task);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', (string) $task->getWebhookToken());
        self::assertNotSame($shared, $task->getWebhookToken());
        self::assertNotSame($other->getWebhookToken(), $task->getWebhookToken());
    }
}
