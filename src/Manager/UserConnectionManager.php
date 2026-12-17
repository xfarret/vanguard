<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\User;
use App\Entity\UserConnection;
use App\Repository\UserConnectionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<UserConnection>
 */
final readonly class UserConnectionManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private UserConnectionRepository $repository,
    ) {
        parent::__construct($entityManager, UserConnection::class);
    }

    public function findOneByProvider(string $provider, string $providerUserId): ?UserConnection
    {
        return $this->repository->findOneBy(['providerName' => $provider, 'providerUserId' => $providerUserId]);
    }

    /**
     * @return list<UserConnection>
     */
    public function findForUser(User $user): array
    {
        return $this->repository->findBy(['user' => $user], ['id' => 'ASC']);
    }

    public function findOneForUser(User $user, string $provider): ?UserConnection
    {
        return $this->repository->findOneBy(['user' => $user, 'providerName' => $provider]);
    }
}
