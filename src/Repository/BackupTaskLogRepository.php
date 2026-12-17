<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\User;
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

    /**
     * Nombre de sauvegardes d'un utilisateur, et de sauvegardes réussies, créées entre deux
     * dates incluses (User::generateBackupSummaryData() dans Laravel).
     *
     * @return array{total: int, successful: int}
     */
    public function countForUserBetween(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        /** @var array{total: int|string, successful: int|string|null} $row */
        $row = $this->createQueryBuilder('l')
            ->select('COUNT(l.id) AS total', 'SUM(CASE WHEN l.successfulAt IS NOT NULL THEN 1 ELSE 0 END) AS successful')
            ->join('l.backupTask', 't')
            ->andWhere('t.user = :user')
            ->andWhere('l.createdAt BETWEEN :start AND :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleResult();

        return ['total' => (int) $row['total'], 'successful' => (int) $row['successful']];
    }

    /**
     * Date de la dernière sauvegarde réussie de chaque tâche, indexée par identifiant.
     *
     * @return array<int, \DateTimeImmutable>
     */
    public function lastSuccessByTask(): array
    {
        /** @var list<array{task: int|string, last: string}> $rows */
        $rows = $this->createQueryBuilder('l')
            ->select('IDENTITY(l.backupTask) AS task', 'MAX(l.successfulAt) AS last')
            ->andWhere('l.successfulAt IS NOT NULL')
            ->groupBy('l.backupTask')
            ->getQuery()
            ->getArrayResult();

        $last = [];
        foreach ($rows as $row) {
            $last[(int) $row['task']] = new \DateTimeImmutable($row['last']);
        }

        return $last;
    }
}
