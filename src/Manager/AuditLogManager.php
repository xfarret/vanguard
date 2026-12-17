<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\AuditLogRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<AuditLog>
 */
final readonly class AuditLogManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private AuditLogRepository $repository,
    ) {
        parent::__construct($entityManager, AuditLog::class);
    }

    public function existsForUser(User $user): bool
    {
        return $this->repository->existsForUser($user);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, string $search, int $page, int $perPage): Page
    {
        return $this->repository->paginateForUser($user, $search, $page, $perPage);
    }

    /**
     * @return list<AuditLog>
     */
    public function findForUser(User $user, string $search): array
    {
        return $this->repository->findForUser($user, $search);
    }

    public function findOneForUser(int $id, User $user): ?AuditLog
    {
        return $this->repository->findOneForUser($id, $user);
    }
}
