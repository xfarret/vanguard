<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\FailedMessageListener;
use App\Message\SendBackupTaskNotification;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

final class FailedMessageListenerTest extends TestCase
{
    public function testAMessageThatGoesToTheFailureTransportIsReported(): void
    {
        $logger = $this->logger();
        $event = new WorkerMessageFailedEvent(new Envelope(new SendBackupTaskNotification(1, 2)), 'async', new \RuntimeException('webhook down'));

        new FailedMessageListener($logger)($event);

        self::assertSame(['critical: Message App\Message\SendBackupTaskNotification from the async transport failed and was not retried: webhook down'], $logger->messages);
    }

    public function testAMessageThatWillBeRetriedIsNotReported(): void
    {
        $logger = $this->logger();
        $event = new WorkerMessageFailedEvent(new Envelope(new SendBackupTaskNotification(1, 2)), 'async', new \RuntimeException('webhook down'));
        $event->setForRetry();

        new FailedMessageListener($logger)($event);

        self::assertSame([], $logger->messages);
    }

    /**
     * @return AbstractLogger&object{messages: list<string>}
     */
    private function logger(): AbstractLogger
    {
        return new class () extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $replace = [];
                foreach ($context as $key => $value) {
                    if (\is_string($value)) {
                        $replace['{'.$key.'}'] = $value;
                    }
                }
                $this->messages[] = $level.': '.strtr((string) $message, $replace);
            }
        };
    }
}
