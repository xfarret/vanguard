<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Tag;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tag>
 */
class TagRepository extends ServiceEntityRepository
{
    use OwnedByUserTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page, int $perPage): Page
    {
        $query = $this->createQueryBuilder('t')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user)
            ->orderBy('t.createdAt', \SortDirection::Descending)
            ->addOrderBy('t.id', \SortDirection::Descending);

        return Page::fromQuery($query, $page, $perPage, 'tags');
    }
}
