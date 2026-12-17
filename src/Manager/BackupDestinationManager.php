<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\BackupDestination;
use App\Entity\User;
use App\Repository\BackupDestinationRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<BackupDestination>
 */
final readonly class BackupDestinationManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private BackupDestinationRepository $repository,
    ) {
        parent::__construct($entityManager);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page): Page
    {
        return $this->repository->paginateForUser($user, $page, $user->getPaginationCount());
    }

    public function existsForUser(User $user): bool
    {
        return null !== $this->repository->findOneBy(['user' => $user]);
    }

    public function findFirstForUser(User $user): ?BackupDestination
    {
        return $this->repository->findOneBy(['user' => $user], ['id' => 'ASC']);
    }
}
