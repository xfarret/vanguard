<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Mercure;

use App\Entity\BackupTask;
use App\Service\Mercure\LiveUpdateService;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;

final class LiveUpdateServiceTest extends TestCase
{
    public function testAPublishingErrorIsLoggedAndDoesNotStopTheCaller(): void
    {
        $hub = new MockHub('http://mercure.test', new StaticTokenProvider('token'), static function (Update $update): string {
            throw new \RuntimeException('hub unreachable');
        });
        $logger = new class () extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->messages[] = $level.': '.strtr((string) $message, ['{topic}' => (string) ($context['topic'] ?? ''), '{error}' => (string) ($context['error'] ?? '')]);
            }
        };
        $task = new BackupTask()->setStatus(BackupTask::STATUS_RUNNING);

        new LiveUpdateService($hub, $logger)->backupTaskStatusChanged($task);

        self::assertSame(['warning: Unable to publish the update of /backup-tasks/0 to Mercure: hub unreachable'], $logger->messages);
    }
}
