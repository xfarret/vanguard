<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserSuspension;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<UserSuspension>
 */
class UserSuspensionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, UserSuspension::class);
    }

    /**
     * Suspensions en cours, tous utilisateurs confondus (scope Laravel active()).
     *
     * @return list<UserSuspension>
     */
    public function findActive(): array
    {
        /** @var list<UserSuspension> */
        return $this->currentQueryBuilder()
            ->andWhere('s.suspendedAt IS NOT NULL')
            ->getQuery()
            ->getResult();
    }

    /**
     * Le compte est-il suspendu ? (User::hasSuspendedAccount() dans Laravel).
     */
    public function hasSuspendedAccount(User $user): bool
    {
        return $this->findActiveForUser($user) instanceof \App\Entity\UserSuspension;
    }

    /**
     * Suspension en cours la plus récente d'un utilisateur (User::getActiveSuspension()).
     */
    public function findActiveForUser(User $user): ?UserSuspension
    {
        /** @var UserSuspension|null */
        return $this->currentQueryBuilder()
            ->andWhere('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.suspendedAt', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * L'utilisateur a-t-il déjà été suspendu, suspension levée ou arrivée à son terme ?
     * (User::hasPreviousSuspension() dans Laravel).
     */
    public function hasPreviousSuspension(User $user): bool
    {
        return (bool) $this->createQueryBuilder('s')
            ->select('1')
            ->andWhere('s.user = :user')
            ->andWhere('s.liftedAt IS NOT NULL OR s.suspendedUntil <= :now')
            ->setParameter('user', $user)
            ->setParameter('now', $this->clock->now())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Suspensions non levées dont le terme tombe aujourd'hui ou avant : Laravel comparait
     * les dates sans l'heure (whereDate).
     *
     * @return list<UserSuspension>
     */
    public function findEndingByToday(): array
    {
        /** @var list<UserSuspension> */
        return $this->createQueryBuilder('s')
            ->andWhere('s.liftedAt IS NULL')
            ->andWhere('s.suspendedUntil < :tomorrow')
            ->setParameter('tomorrow', $this->clock->now()->modify('tomorrow'))
            ->orderBy('s.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Suspensions non levées et sans terme, ou dont le terme est à venir.
     */
    private function currentQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.liftedAt IS NULL')
            ->andWhere('s.suspendedUntil IS NULL OR s.suspendedUntil > :now')
            ->setParameter('now', $this->clock->now());
    }

    /**
     * Suspensions d'un utilisateur, de la plus récente à la plus ancienne.
     *
     * @return list<UserSuspension>
     */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['suspendedAt' => 'DESC', 'id' => 'DESC']);
    }
}
