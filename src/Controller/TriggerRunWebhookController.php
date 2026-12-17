<?php

declare(strict_types=1);

namespace App\Controller;

use App\Backup\ManualRun;
use App\Repository\BackupTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lance une tâche sur un POST qui porte son jeton (webhook_url de Laravel). Hors du
 * pare-feu : aucune session, aucun jeton CSRF.
 */
#[AsController]
final readonly class TriggerRunWebhookController
{
    public function __construct(
        private ManualRun $manualRun,
        private BackupTaskRepository $tasks,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire(service: 'limiter.backup_task_webhook')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    /**
     * Une tâche inconnue rend la réponse JSON du gestionnaire d'exceptions de Laravel.
     */
    #[Route('/webhooks/backup-tasks/{backupTask}/run', name: 'webhooks.backup-tasks.run', requirements: ['backupTask' => '\d+'], methods: ['POST'])]
    public function __invoke(Request $request, int $backupTask): JsonResponse
    {
        $backupTask = $this->tasks->find($backupTask);
        if (null === $backupTask) {
            return new JsonResponse(['message' => 'Record not found.'], Response::HTTP_NOT_FOUND);
        }

        $token = $request->query->get('token');
        $expected = $backupTask->getWebhookToken();
        if (null === $expected || !\is_string($token) || !hash_equals($expected, $token)) {
            $this->logger->warning('Invalid backup task webhook token', ['task_id' => $backupTask->getId(), 'ip' => $request->getClientIp()]);

            return new JsonResponse(['message' => 'Invalid token'], Response::HTTP_FORBIDDEN);
        }

        if (!$this->limiter->create((string) $backupTask->getId())->consume()->isAccepted()) {
            return new JsonResponse(['message' => 'Too many requests. Please try again later.'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $refusal = $this->manualRun->refusal($backupTask);
        if (null !== $refusal) {
            return new JsonResponse(['message' => $refusal], Response::HTTP_CONFLICT);
        }

        $this->manualRun->start($backupTask);
        $backupTask->setRunWebhookLastUsedAt($this->clock->now());
        $this->entityManager->flush();

        return new JsonResponse(['message' => 'Backup task initiated successfully.'], Response::HTTP_ACCEPTED);
    }
}
