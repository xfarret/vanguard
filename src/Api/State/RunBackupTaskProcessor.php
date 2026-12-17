<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Service\BackupTaskService;
use App\Manager\BackupTaskManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * POST /api/backup-tasks/{id}/run, avec les contrôles de RunBackupTaskController dans le
 * même ordre.
 *
 * @implements ProcessorInterface<null, JsonResponse>
 */
final readonly class RunBackupTaskProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskManager $backupTaskManager,
        private BackupTaskService $backupTaskService,
        #[Autowire(service: 'limiter.api_run_backup_task')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $user = $this->lookup->user();
        if (!$this->limiter->create((string) $user->getId())->consume()->isAccepted()) {
            return self::message('Too many requests. Please try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $task = $this->lookup->find($this->backupTaskManager, $uriVariables['id'] ?? null);
        if (null === $task) {
            return self::message('Backup task not found', Response::HTTP_NOT_FOUND);
        }
        if ($task->getUser() !== $user) {
            return self::message('Access denied. This backup task does not belong to you.', Response::HTTP_FORBIDDEN);
        }
        $refusal = $this->backupTaskService->getRunRefusal($task);
        if (null !== $refusal) {
            return self::message($refusal, Response::HTTP_CONFLICT);
        }

        $this->backupTaskService->start($task);

        return self::message('Backup task initiated successfully.', Response::HTTP_ACCEPTED);
    }

    private static function message(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
