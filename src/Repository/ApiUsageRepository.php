<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ApiUsage;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<ApiUsage>
 */
class ApiUsageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, ApiUsage::class);
    }

    /**
     * Insère la ligne avec DBAL : l'unité de travail de la requête, qui a pu échouer,
     * n'est pas vidée.
     */
    public function record(User $user, string $endpoint, string $method, int $responseStatus, int $responseTimeMs): void
    {
        $now = $this->clock->now();
        $this->getEntityManager()->getConnection()->insert('api_usages', [
            'user_id' => $user->getId(),
            'endpoint' => $endpoint,
            'method' => $method,
            'response_status' => $responseStatus,
            'response_time_ms' => $responseTimeMs,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['created_at' => Types::DATETIME_IMMUTABLE, 'updated_at' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * Appels de chaque jour (UTC) et de chaque méthode HTTP entre deux dates.
     *
     * @return list<array{date: string, method: string, count: int}> date au format AAAA-MM-JJ
     */
    public function countPerDayAndMethodForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT DATE(created_at) AS date, method, COUNT(*) AS count
            FROM api_usages
            WHERE user_id = :user AND created_at BETWEEN :start AND :end
            GROUP BY date, method
            ORDER BY date, method
            SQL, [
            'user' => $user->getId(),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return array_map(static fn (array $row): array => ['date' => (string) $row['date'], 'method' => (string) $row['method'], 'count' => (int) $row['count']], $rows);
    }
}
