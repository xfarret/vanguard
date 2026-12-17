<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupDestination;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BackupDestination>
 */
class BackupDestinationRepository extends ServiceEntityRepository
{
    use OwnedByUserTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BackupDestination::class);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page, int $perPage): Page
    {
        $query = $this->createQueryBuilder('d')
            ->andWhere('d.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.createdAt', \SortDirection::Descending)
            ->addOrderBy('d.id', \SortDirection::Descending);

        return Page::fromQuery($query, $page, $perPage, 'backup-destinations');
    }
}
