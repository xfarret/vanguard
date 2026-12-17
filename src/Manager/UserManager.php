<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<User>
 */
final readonly class UserManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private UserRepository $repository,
    ) {
        parent::__construct($entityManager, User::class);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->repository->findOneBy(['email' => $email]);
    }

    /**
     * @return list<User>
     */
    public function findOptedInToReceiveSummaryEmails(): array
    {
        return $this->repository->findOptedInToReceiveSummaryEmails();
    }

    /**
     * @return list<User>
     */
    public function findWithOutdatedBackupCodes(): array
    {
        return $this->repository->findWithOutdatedBackupCodes();
    }

    /**
     * @return list<User>
     */
    public function findWithQuietModeEndingByToday(): array
    {
        return $this->repository->findWithQuietModeEndingByToday();
    }

    public function countAll(): int
    {
        return $this->repository->count();
    }

    /**
     * @param 'registration'|'login'|'both' $searchType
     *
     * @return list<User>
     */
    public function findByIp(string $ip, string $searchType): array
    {
        return $this->repository->findByIp($ip, $searchType);
    }
}
