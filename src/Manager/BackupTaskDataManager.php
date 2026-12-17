<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\BackupTaskData;
use App\Entity\User;
use App\Repository\BackupTaskDataRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<BackupTaskData>
 */
final readonly class BackupTaskDataManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private BackupTaskDataRepository $repository,
    ) {
        parent::__construct($entityManager, BackupTaskData::class);
    }

    /**
     * @return list<array{month: string, count: int}>
     */
    public function countPerMonthForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->countPerMonthForUser($user, $start, $end);
    }

    /**
     * @return array<string, int> libellé de la tâche => octets
     */
    public function averageSizesForUser(User $user): array
    {
        return $this->repository->averageSizesForUser($user);
    }

    public function sumSizeForUser(User $user, ?\DateTimeImmutable $since = null): int
    {
        return $this->repository->sumSizeForUser($user, $since);
    }

    /**
     * @return list<array{date: string, type: string, count: int}>
     */
    public function countPerDayAndTypeForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->countPerDayAndTypeForUser($user, $start, $end);
    }

    /**
     * @return array<string, int> type => octets
     */
    public function averageSizeByTypeForUser(User $user): array
    {
        return $this->repository->averageSizeByTypeForUser($user);
    }

    /**
     * @return list<array{date: string, seconds: float}>
     */
    public function averageDurationPerDayForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->averageDurationPerDayForUser($user, $start, $end);
    }
}
