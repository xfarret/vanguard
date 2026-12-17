<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\User;
use App\Repository\BackupTaskLogRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<BackupTaskLog>
 */
final readonly class BackupTaskLogManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private BackupTaskLogRepository $repository,
    ) {
        parent::__construct($entityManager, BackupTaskLog::class);
    }

    public function findLatestForTask(BackupTask $task): ?BackupTaskLog
    {
        return $this->repository->findLatestForTask($task);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateFinishedForUser(User $user, int $page, int $perPage): Page
    {
        return $this->repository->paginateFinishedForUser($user, $page, $perPage);
    }

    public function existsForUser(User $user): bool
    {
        return $this->repository->countForUser($user) > 0;
    }

    /**
     * @return array{total: int, successful: int}
     */
    public function countForUserBetween(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->countForUserBetween($user, $start, $end);
    }

    /**
     * @return list<array{month: string, total: int, successful: int}>
     */
    public function countPerMonthForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->countPerMonthForUser($user, $start, $end);
    }

    public function removeAllForUser(User $user): void
    {
        $this->repository->deleteAllForUser($user);
    }

    /**
     * Page d'une collection de l'API : les journaux des tâches de l'utilisateur, par identifiant.
     *
     * @return Page<mixed>
     */
    public function paginateByIdForUser(User $user, int $page, int $perPage): Page
    {
        return $this->repository->paginateByIdForUser($user, $page, $perPage);
    }

    public function countFinishedForUser(User $user): int
    {
        return $this->repository->countFinishedForUser($user);
    }

    /**
     * @return array<int, \DateTimeImmutable> identifiant de la tâche => dernière réussite
     */
    public function lastSuccessByTask(): array
    {
        return $this->repository->lastSuccessByTask();
    }
}
