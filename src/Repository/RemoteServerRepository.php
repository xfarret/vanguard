<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RemoteServer;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RemoteServer>
 */
class RemoteServerRepository extends ServiceEntityRepository
{
    use OwnedByUserTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RemoteServer::class);
    }

    /**
     * Serveurs d'un utilisateur, sans ceux marqués pour suppression.
     *
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page, int $perPage): Page
    {
        $query = $this->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->andWhere('s.markedForDeletionAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('s.createdAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending);

        return Page::fromQuery($query, $page, $perPage, 'remote-servers');
    }
}
