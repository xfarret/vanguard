<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use App\Entity\Script;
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
}
