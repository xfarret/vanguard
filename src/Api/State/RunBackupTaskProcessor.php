<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\BackupTask;
use App\Mercure\LiveUpdates;
use App\Message\RunBackupTask;
use App\Repository\BackupTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * POST /api/backup-tasks/{id}/run, avec les contrôles de RunBackupTaskController dans le
 * même ordre. La tâche passe « en cours » avant l'envoi du message, comme markAsRunning() :
 * avec la date du dernier signe de vie, RunDueBackupTasksHandler la remet à « prête » si
 * le worker ne la lance pas.
 *
 * @implements ProcessorInterface<null, JsonResponse>
 */
final readonly class RunBackupTaskProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskRepository $tasks,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private LiveUpdates $liveUpdates,
        private ClockInterface $clock,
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

        $task = $this->lookup->find(BackupTask::class, $uriVariables['id'] ?? null);

        return match (true) {
            null === $task => self::message('Backup task not found', Response::HTTP_NOT_FOUND),
            $task->getUser() !== $user => self::message('Access denied. This backup task does not belong to you.', Response::HTTP_FORBIDDEN),
            $task->isPaused() => self::message('The backup task is currently paused and cannot be executed.', Response::HTTP_CONFLICT),
            $this->tasks->isAnotherTaskRunningOnSameServer($task) => self::message('Another task is currently running on the same remote server. Please try again later.', Response::HTTP_CONFLICT),
            BackupTask::STATUS_RUNNING === $task->getStatus() => self::message('The backup task is already running.', Response::HTTP_CONFLICT),
            default => $this->run($task),
        };
    }

    private function run(BackupTask $task): JsonResponse
    {
        $task->setStatus(BackupTask::STATUS_RUNNING)->setLastScriptUpdateAt($this->clock->now());
        $this->entityManager->flush();
        $this->liveUpdates->backupTaskStatusChanged($task);
        $this->bus->dispatch(new RunBackupTask((int) $task->getId()));

        return self::message('Backup task initiated successfully.', Response::HTTP_ACCEPTED);
    }

    private static function message(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status);
    }
}
