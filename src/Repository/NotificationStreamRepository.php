<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\NotificationStream;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NotificationStream>
 */
class NotificationStreamRepository extends ServiceEntityRepository
{
    use OwnedByUserTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationStream::class);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page, int $perPage): Page
    {
        $query = $this->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.id', \SortDirection::Descending);

        return Page::fromQuery($query, $page, $perPage, 'notification-streams');
    }
}
