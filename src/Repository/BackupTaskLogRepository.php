<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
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

    public function findLatestForTask(BackupTask $task): ?BackupTaskLog
    {
        return $this->findOneBy(['backupTask' => $task], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * Journaux terminés des tâches d'un utilisateur, du plus récent au plus ancien.
     *
     * @return Page<mixed>
     */
    public function paginateFinishedForUser(User $user, int $page, int $perPage): Page
    {
        $query = $this->forUser($user)
            ->addSelect('t', 'd')
            ->join('t.backupDestination', 'd')
            ->andWhere('l.finishedAt IS NOT NULL')
            ->orderBy('l.createdAt', \SortDirection::Descending)
            ->addOrderBy('l.id', \SortDirection::Descending);

        return Page::fromQuery($query, $page, $perPage, 'backup-task-logs');
    }

    public function countForUser(User $user): int
    {
        return (int) $this->forUser($user)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * Le DQL DELETE n'accepte pas de jointure : les identifiants sont lus d'abord.
     */
    public function deleteAllForUser(User $user): void
    {
        $ids = array_column($this->forUser($user)->select('l.id')->getQuery()->getScalarResult(), 'id');
        if ([] !== $ids) {
            $this->createQueryBuilder('l')->delete()->where('l.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->execute();
        }
    }

    /**
     * Sauvegardes et sauvegardes réussies de chaque mois entre deux dates
     * (getBackupSuccessRateData).
     *
     * @return list<array{month: string, total: int, successful: int}> mois au format AAAA-MM
     */
    public function countPerMonthForUser(User $user, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT DATE_TRUNC('month', l.created_at)::date AS month, COUNT(*) AS total,
                SUM(CASE WHEN l.successful_at IS NOT NULL THEN 1 ELSE 0 END) AS successful
            FROM backup_task_logs l
            JOIN backup_tasks t ON t.id = l.backup_task_id
            WHERE t.user_id = :user AND l.created_at BETWEEN :start AND :end
            GROUP BY month
            ORDER BY month
            SQL, [
            'user' => $user->getId(),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
        ]);

        return array_map(static fn (array $row): array => [
            'month' => substr((string) $row['month'], 0, 7),
            'total' => (int) $row['total'],
            'successful' => (int) $row['successful'],
        ], $rows);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateByIdForUser(User $user, int $page, int $perPage): Page
    {
        return Page::fromQuery($this->forUser($user)->orderBy('l.id'), $page, $perPage);
    }

    public function countFinishedForUser(User $user): int
    {
        return (int) $this->forUser($user)->select('COUNT(l.id)')->andWhere('l.finishedAt IS NOT NULL')->getQuery()->getSingleScalarResult();
    }

    private function forUser(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('l')
            ->join('l.backupTask', 't')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user);
    }
}
