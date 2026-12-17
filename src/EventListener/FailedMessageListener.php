<?php

declare(strict_types=1);

namespace App\EventListener;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

/**
 * Alerte quand un message part dans le transport d'échec, après ses nouveaux essais : le
 * message est journalisé en critique, donc envoyé à Sentry. Le message se consulte avec
 * messenger:failed:show et se relance avec messenger:failed:retry.
 */
final readonly class FailedMessageListener
{
    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        if ($event->willRetry()) {
            return;
        }

        $this->logger->critical('Message {class} from the {transport} transport failed and was not retried: {error}', [
            'class' => $event->getEnvelope()->getMessage()::class,
            'transport' => $event->getReceiverName(),
            'error' => $event->getThrowable()->getMessage(),
            'exception' => $event->getThrowable(),
        ]);
    }
}
