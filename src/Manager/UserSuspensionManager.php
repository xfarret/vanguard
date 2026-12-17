<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\User;
use App\Entity\UserSuspension;
use App\Repository\UserSuspensionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<UserSuspension>
 */
final readonly class UserSuspensionManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private UserSuspensionRepository $repository,
    ) {
        parent::__construct($entityManager, UserSuspension::class);
    }

    public function hasSuspendedAccount(User $user): bool
    {
        return $this->repository->hasSuspendedAccount($user);
    }

    /**
     * @return list<UserSuspension>
     */
    public function findEndingByToday(): array
    {
        return $this->repository->findEndingByToday();
    }

    public function findActiveForUser(User $user): ?UserSuspension
    {
        return $this->repository->findActiveForUser($user);
    }

    /**
     * @return list<UserSuspension>
     */
    public function findForUser(User $user): array
    {
        return $this->repository->findForUser($user);
    }
}
