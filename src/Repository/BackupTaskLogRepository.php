<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BackupTaskLog>
 */
class BackupTaskLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BackupTaskLog::class);
    }

    /**
     * Journaux terminés d'une tâche, du plus récent au plus ancien (scope Laravel finished()).
     *
     * @return list<BackupTaskLog>
     */
    public function findFinishedForTask(BackupTask $backupTask): array
    {
        /** @var list<BackupTaskLog> */
        return $this->createQueryBuilder('l')
            ->andWhere('l.backupTask = :task')
            ->andWhere('l.finishedAt IS NOT NULL')
            ->setParameter('task', $backupTask)
            ->orderBy('l.createdAt', \SortDirection::Descending)
            ->addOrderBy('l.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }
}
