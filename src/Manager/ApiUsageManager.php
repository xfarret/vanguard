<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\ApiUsage;
use App\Entity\User;
use App\Repository\ApiUsageRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<ApiUsage>
 */
final readonly class ApiUsageManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private ApiUsageRepository $repository,
    ) {
        parent::__construct($entityManager, ApiUsage::class);
    }

    public function record(User $user, string $endpoint, string $method, int $responseStatus, int $responseTimeMs): void
    {
        $this->repository->record($user, $endpoint, $method, $responseStatus, $responseTimeMs);
    }

    /**
     * @return list<array{date: string, method: string, count: int}>
     */
    public function countPerDayAndMethodForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->countPerDayAndMethodForUser($user, $start, $end);
    }
}
