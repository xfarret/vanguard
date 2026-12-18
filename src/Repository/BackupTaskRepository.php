<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use App\Entity\Script;
use App\Entity\Taggable;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BackupTask>
 */
class BackupTaskRepository extends ServiceEntityRepository
{
    use OwnedByUserTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BackupTask::class);
    }

    /**
     * Tâches auxquelles un script est rattaché.
     *
     * @return list<BackupTask>
     */
    public function findWithScript(Script $script): array
    {
        /** @var list<BackupTask> */
        return $this->createQueryBuilder('t')
            ->andWhere(':script MEMBER OF t.scripts')
            ->setParameter('script', $script)
            ->orderBy('t.label')
            ->getQuery()
            ->getResult();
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

    /**
     * Tâches que le planning peut lancer : prêtes et sans pause.
     *
     * @return list<BackupTask>
     */
    public function findSchedulable(): array
    {
        /** @var list<BackupTask> */
        return $this->createQueryBuilder('t')
            ->andWhere('t.status = :ready')
            ->andWhere('t.pausedAt IS NULL')
            ->setParameter('ready', BackupTask::STATUS_READY)
            ->orderBy('t.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Tâches restées « en cours » sans signe de vie depuis $before : leur worker s'est
     * arrêté sans les remettre à « prête ».
     *
     * @return list<BackupTask>
     */
    public function findRunningWithoutUpdateSince(\DateTimeImmutable $before): array
    {
        /** @var list<BackupTask> */
        return $this->createQueryBuilder('t')
            ->andWhere('t.status = :running')
            ->andWhere('t.lastScriptUpdateAt < :before')
            ->setParameter('running', BackupTask::STATUS_RUNNING)
            ->setParameter('before', $before)
            ->orderBy('t.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Une autre tâche du même serveur est-elle en cours (isAnotherTaskRunningOnSameRemoteServer()) ?
     */
    public function isAnotherTaskRunningOnSameServer(BackupTask $task): bool
    {
        return null !== $this->createQueryBuilder('t')
            ->select('t.id')
            ->andWhere('t.remoteServer = :server')
            ->andWhere('t.status = :running')
            ->andWhere('t.id <> :id')
            ->setParameter('server', $task->getRemoteServer())
            ->setParameter('running', BackupTask::STATUS_RUNNING)
            ->setParameter('id', $task->getId())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Tâches d'un utilisateur, épinglées d'abord, filtrées par libellé, statut et tag.
     *
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, string $search, ?string $status, ?int $tagId, int $page, int $perPage): Page
    {
        $query = $this->createQueryBuilder('t')
            ->addSelect('CASE WHEN t.favouritedAt IS NULL THEN 1 ELSE 0 END AS HIDDEN unpinned')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user)
            ->orderBy('unpinned', \SortDirection::Ascending)
            ->addOrderBy('t.favouritedAt', \SortDirection::Descending)
            ->addOrderBy('t.id', \SortDirection::Descending);
        if (null !== $tagId) {
            $query->andWhere('EXISTS (SELECT 1 FROM '.Taggable::class.' link WHERE link.taggableType = :taggableType AND link.taggableId = t.id AND IDENTITY(link.tag) = :tag)')
                ->setParameter('taggableType', Taggable::TYPE_BACKUP_TASK)
                ->setParameter('tag', $tagId);
        }
        if (null !== $status) {
            $query->andWhere('t.status = :status')->setParameter('status', $status);
        }
        if ('' !== $search) {
            $query->andWhere('LOWER(t.label) LIKE :search')->setParameter('search', '%'.mb_strtolower($search).'%');
        }

        return Page::fromQuery($query, $page, $perPage, 'backup-tasks');
    }

    /**
     * Nombre de tâches de chaque type (backupTasksCountByType).
     *
     * @return array<string, int> type => nombre
     */
    public function countByTypeForUser(User $user): array
    {
        /** @var list<array{type: string, count: int|string}> $rows */
        $rows = $this->createQueryBuilder('t')
            ->select('t.type', 'COUNT(t.id) AS count')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user)
            ->groupBy('t.type')
            ->getQuery()
            ->getArrayResult();

        return array_column(array_map(static fn (array $row): array => ['type' => $row['type'], 'count' => (int) $row['count']], $rows), 'count', 'type');
    }

    public function countPausedForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.user = :user')
            ->andWhere('t.pausedAt IS NOT NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countCreatedForUserSince(User $user, \DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->andWhere('t.user = :user')
            ->andWhere('t.createdAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
