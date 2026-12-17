<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\BackupTask;
use App\Message\RunBackupTask;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/BackupTasks/Webhooks/BackupTaskWebhookTest de Laravel.
 */
final class TriggerRunWebhookControllerTest extends WebTestCase
{
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testATaskIsRunWithAValidToken(): void
    {
        $task = BackupTaskFactory::createOne();

        $this->post($task, $task->getWebhookToken());

        self::assertResponseStatusCodeSame(202);
        self::assertSame(['message' => 'Backup task initiated successfully.'], $this->json());
        $fresh = $this->refreshed($task);
        self::assertSame(BackupTask::STATUS_RUNNING, $fresh->getStatus());
        self::assertNotNull($fresh->getRunWebhookLastUsedAt());
        self::assertQueuedMessageCount(1, 'backups', RunBackupTask::class);
    }

    public function testAnInvalidTokenIsRejected(): void
    {
        $task = BackupTaskFactory::createOne();

        $this->post($task, 'invalid-token');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Invalid token'], $this->json());
        self::assertNull($this->refreshed($task)->getRunWebhookLastUsedAt());
    }

    public function testAMissingTokenIsRejected(): void
    {
        $this->post(BackupTaskFactory::createOne(), null);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAPausedTaskIsRejected(): void
    {
        $task = BackupTaskFactory::createOne(['pausedAt' => new \DateTimeImmutable()]);

        $this->post($task, $task->getWebhookToken());

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'The backup task is currently paused and cannot be executed.'], $this->json());
        self::assertNull($this->refreshed($task)->getRunWebhookLastUsedAt());
    }

    public function testARunningTaskIsRejected(): void
    {
        $task = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING]);

        $this->post($task, $task->getWebhookToken());

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'The backup task is already running.'], $this->json());
    }

    public function testATaskIsRejectedWhenAnotherRunsOnTheSameServer(): void
    {
        $server = RemoteServerFactory::createOne();
        BackupTaskFactory::createOne(['remoteServer' => $server, 'status' => BackupTask::STATUS_RUNNING]);
        $task = BackupTaskFactory::createOne(['remoteServer' => $server]);

        $this->post($task, $task->getWebhookToken());

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'Another task is currently running on the same remote server. Please try again later.'], $this->json());
        self::assertSame(BackupTask::STATUS_READY, $this->refreshed($task)->getStatus());
    }

    public function testTheWebhookIsRateLimited(): void
    {
        $task = BackupTaskFactory::createOne(['status' => BackupTask::STATUS_RUNNING]);
        for ($i = 0; $i < 10; ++$i) {
            $this->post($task, $task->getWebhookToken());
        }

        $this->post($task, $task->getWebhookToken());

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['message' => 'Too many requests. Please try again later.'], $this->json());
    }

    public function testAnUnknownTaskReturnsNotFound(): void
    {
        $this->client->request('POST', '/webhooks/backup-tasks/123456789/run', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['message' => 'Record not found.'], $this->json());
    }

    private function post(BackupTask $task, ?string $token): void
    {
        $query = null === $token ? '' : '?token='.$token;
        $this->client->request('POST', '/webhooks/backup-tasks/'.$task->getId().'/run'.$query, server: ['HTTP_ACCEPT' => 'application/json']);
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }

    private function refreshed(BackupTask $task): BackupTask
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $fresh = $entityManager->find(BackupTask::class, $task->getId());
        self::assertInstanceOf(BackupTask::class, $fresh);

        return $fresh;
    }
}
