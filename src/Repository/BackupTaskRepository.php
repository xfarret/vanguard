<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BackupTask>
 */
class BackupTaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BackupTask::class);
    }

    /**
     * Tâches qui ne sont pas en pause (scope Laravel notPaused()).
     *
     * @return list<BackupTask>
     */
    public function findNotPaused(): array
    {
        /** @var list<BackupTask> */
        return $this->createQueryBuilder('t')
            ->andWhere('t.pausedAt IS NULL')
            ->orderBy('t.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Tâches prêtes, c'est-à-dire qui ne tournent pas (scope Laravel ready()).
     *
     * @return list<BackupTask>
     */
    public function findReady(): array
    {
        return $this->findBy(['status' => BackupTask::STATUS_READY], ['id' => 'ASC']);
    }
}
