<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Repository\PersonalAccessTokenRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<PersonalAccessToken>
 */
final readonly class PersonalAccessTokenManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private PersonalAccessTokenRepository $repository,
    ) {
        parent::__construct($entityManager, PersonalAccessToken::class);
    }

    /**
     * @return list<PersonalAccessToken>
     */
    public function findNeedingNotification(): array
    {
        return $this->repository->findNeedingNotification();
    }

    public function owner(PersonalAccessToken $token): ?User
    {
        return $this->repository->owner($token);
    }

    public function deleteExpiredBefore(int $hours): int
    {
        return $this->repository->deleteExpiredBefore($hours);
    }

    public function findByPlainTextToken(#[\SensitiveParameter] string $plainTextToken): ?PersonalAccessToken
    {
        return $this->repository->findByPlainTextToken($plainTextToken);
    }
}
