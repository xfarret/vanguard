<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Service\UserSuspensionService;
use App\Manager\UserSuspensionManager;
use App\Message\LiftSuspension;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Remplace LiftSuspensionsOnUserJob.
 */
#[AsMessageHandler]
final readonly class LiftSuspensionHandler
{
    public function __construct(
        private UserSuspensionManager $userSuspensionManager,
        private UserSuspensionService $userSuspensionService,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(LiftSuspension $message): void
    {
        $suspension = $this->userSuspensionManager->find($message->suspensionId);
        if (null === $suspension || null !== $suspension->getLiftedAt()) {
            $this->logger->warning('Unsuspending user "{id}" does not exist.', ['id' => $message->suspensionId]);

            return;
        }
        $this->userSuspensionService->lift($suspension);
    }
}
