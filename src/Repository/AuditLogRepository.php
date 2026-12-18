<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    public function existsForUser(User $user): bool
    {
        return null !== $this->createQueryBuilder('a')
            ->select('a.id')
            ->andWhere('a.userId = :user')
            ->setParameter('user', $user->getId())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, string $search, int $page, int $perPage): Page
    {
        return Page::fromQuery($this->searchForUser($user, $search), $page, $perPage);
    }

    /**
     * @return list<AuditLog>
     */
    public function findForUser(User $user, string $search): array
    {
        /** @var list<AuditLog> */
        return $this->searchForUser($user, $search)->getQuery()->getResult();
    }

    public function findOneForUser(int $id, User $user): ?AuditLog
    {
        return $this->findOneBy(['id' => $id, 'userId' => $user->getId()]);
    }

    /**
     * Journaux de l'utilisateur, du plus récent au plus ancien (getFilteredQuery()). Chaque
     * mot de la recherche doit se trouver dans le message ou le nom de l'utilisateur, sauf
     * « created:AAAA-MM-JJ », qui garde les journaux de ce jour (UTC).
     */
    private function searchForUser(User $user, string $search): QueryBuilder
    {
        $query = $this->createQueryBuilder('a')
            ->join(User::class, 'u', 'ON', 'u.id = a.userId')
            ->andWhere('a.userId = :user')
            ->setParameter('user', $user->getId())
            ->orderBy('a.createdAt', \SortDirection::Descending)
            ->addOrderBy('a.id', \SortDirection::Descending);

        foreach (preg_split('/\s+/', $search, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $index => $term) {
            if (0 === stripos($term, 'created:')) {
                $day = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($term, 8), new \DateTimeZone('UTC'));
                if (false === $day) {
                    $query->andWhere('1 = 0');

                    continue;
                }
                $query->andWhere(\sprintf('a.createdAt >= :day%1$d AND a.createdAt < :next%1$d', $index))
                    ->setParameter('day'.$index, $day)
                    ->setParameter('next'.$index, $day->modify('+1 day'));

                continue;
            }
            $query->andWhere(\sprintf('LOWER(a.message) LIKE :term%1$d OR LOWER(u.name) LIKE :term%1$d', $index))
                ->setParameter('term'.$index, '%'.addcslashes(mb_strtolower($term), '%_\\').'%');
        }

        return $query;
    }
}
