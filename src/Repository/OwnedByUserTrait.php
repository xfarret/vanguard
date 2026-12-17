<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Ui\Page;

/**
 * Requêtes communes aux entités qui ont une relation « user ».
 */
trait OwnedByUserTrait
{
    /**
     * Page d'une collection de l'API : les entités de l'utilisateur, par identifiant.
     *
     * @return Page<mixed>
     */
    public function paginateByIdForUser(User $user, int $page, int $perPage): Page
    {
        $query = $this->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.id');

        return Page::fromQuery($query, $page, $perPage);
    }

    /**
     * @return list<int>
     */
    public function findIdsForUser(User $user): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->createQueryBuilder('e')
            ->select('e.id')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.id')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }
}
