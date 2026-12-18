<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTaskData;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BackupTaskData>
 */
class BackupTaskDataRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BackupTaskData::class);
    }

    /**
     * Sauvegardes de chaque mois entre deux dates (logsCountPerMonthForLastSixMonths).
     *
     * @return list<array{month: string, count: int}> premier jour du mois
     */
    public function countPerMonthForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT COUNT(*) AS count, DATE_TRUNC('month', d.created_at) AS month_date
            FROM backup_task_data d
            JOIN backup_tasks t ON t.id = d.backup_task_id
            WHERE t.user_id = :user AND d.created_at >= :start AND d.created_at <= :end
            GROUP BY month_date
            ORDER BY month_date
            SQL, [
            'user' => $user->getId(),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return array_map(static fn (array $row): array => ['month' => (string) $row['month_date'], 'count' => (int) $row['count']], $rows);
    }

    /**
     * Taille moyenne des sauvegardes des 100 tâches sauvegardées le plus récemment
     * (backupSizeByTypeData).
     *
     * @return array<string, int> libellé de la tâche => octets
     */
    public function averageSizesForUser(User $user): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT t.label, AVG(d.size) AS average_size
            FROM backup_task_data d
            JOIN backup_tasks t ON t.id = d.backup_task_id
            WHERE d.size > 0 AND d.backup_task_id IN (
                SELECT d2.backup_task_id
                FROM backup_task_data d2
                JOIN backup_tasks t2 ON t2.id = d2.backup_task_id
                WHERE d2.size > 0 AND t2.user_id = :user
                GROUP BY d2.backup_task_id
                ORDER BY MAX(d2.created_at) DESC
                LIMIT 100
            )
            GROUP BY t.id, t.label, t.type
            SQL, ['user' => $user->getId()]);

        $sizes = [];
        foreach ($rows as $row) {
            $sizes[(string) $row['label']] = (int) $row['average_size'];
        }

        return $sizes;
    }

    /**
     * Octets sauvegardés depuis une date, ou depuis toujours.
     */
    public function sumSizeForUser(User $user, ?\DateTimeImmutable $since = null): int
    {
        $query = $this->createQueryBuilder('d')
            ->select('COALESCE(SUM(d.size), 0)')
            ->join('d.backupTask', 't')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user);
        if ($since instanceof \DateTimeImmutable) {
            $query->andWhere('d.createdAt >= :since')->setParameter('since', $since);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * Sauvegardes de chaque jour (UTC) et de chaque type de tâche entre deux dates.
     *
     * @return list<array{date: string, type: string, count: int}> date au format AAAA-MM-JJ
     */
    public function countPerDayAndTypeForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT DATE(d.created_at) AS date, t.type, COUNT(*) AS count
            FROM backup_task_data d
            JOIN backup_tasks t ON t.id = d.backup_task_id
            WHERE t.user_id = :user AND d.created_at BETWEEN :start AND :end
            GROUP BY date, t.type
            ORDER BY date
            SQL, [
            'user' => $user->getId(),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return array_map(static fn (array $row): array => ['date' => (string) $row['date'], 'type' => (string) $row['type'], 'count' => (int) $row['count']], $rows);
    }

    /**
     * Taille moyenne des sauvegardes de chaque type de tâche (getAverageBackupSizeData).
     *
     * @return array<string, int> type => octets
     */
    public function averageSizeByTypeForUser(User $user): array
    {
        /** @var list<array{type: string, average_size: int|float|string|null}> $rows */
        $rows = $this->createQueryBuilder('d')
            ->select('t.type', 'AVG(d.size) AS average_size')
            ->join('d.backupTask', 't')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user)
            ->groupBy('t.type')
            ->orderBy('t.type')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(static fn (array $row): array => ['type' => $row['type'], 'size' => (int) $row['average_size']], $rows), 'size', 'type');
    }

    /**
     * Durée moyenne des sauvegardes de chaque jour (UTC) entre deux dates
     * (getCompletionTimeData). Les durées reprises de Laravel peuvent être au format H:i:s.
     *
     * @return list<array{date: string, seconds: float}> date au format AAAA-MM-JJ
     */
    public function averageDurationPerDayForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT DATE(d.created_at) AS date, AVG(
                CASE
                    WHEN d.duration ~ '^\d+$' THEN d.duration::integer
                    WHEN d.duration ~ '^\d+:\d+:\d+$' THEN
                        SPLIT_PART(d.duration, ':', 1)::integer * 3600
                        + SPLIT_PART(d.duration, ':', 2)::integer * 60
                        + SPLIT_PART(d.duration, ':', 3)::integer
                    ELSE 0
                END
            ) AS seconds
            FROM backup_task_data d
            JOIN backup_tasks t ON t.id = d.backup_task_id
            WHERE t.user_id = :user AND d.created_at BETWEEN :start AND :end
            GROUP BY date
            ORDER BY date
            SQL, [
            'user' => $user->getId(),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return array_map(static fn (array $row): array => ['date' => (string) $row['date'], 'seconds' => (float) $row['seconds']], $rows);
    }
}
