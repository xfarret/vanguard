<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\User;
use App\Ui\Page;

/**
 * Lectures communes aux entités qui ont une relation « user ». Le Repository utilise
 * OwnedByUserTrait.
 */
trait OwnedByUserManagerTrait
{
    /**
     * @return Page<mixed>
     */
    public function paginateByIdForUser(User $user, int $page, int $perPage): Page
    {
        return $this->repository->paginateByIdForUser($user, $page, $perPage);
    }

    /**
     * @return list<int>
     */
    public function findIdsForUser(User $user): array
    {
        return $this->repository->findIdsForUser($user);
    }

    public function countForUser(User $user): int
    {
        return $this->repository->count(['user' => $user]);
    }
}
