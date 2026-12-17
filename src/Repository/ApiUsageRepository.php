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
}
