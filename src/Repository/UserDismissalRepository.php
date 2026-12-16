<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\UserDismissal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserDismissal>
 */
class UserDismissalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserDismissal::class);
    }

    /**
     * @return list<UserDismissal>
     */
    public function findByType(string $dismissableType): array
    {
        return $this->findBy(['dismissableType' => $dismissableType], ['id' => 'ASC']);
    }
}
