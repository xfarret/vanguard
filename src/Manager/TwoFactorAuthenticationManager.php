<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use App\Repository\TwoFactorAuthenticationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<TwoFactorAuthentication>
 */
final readonly class TwoFactorAuthenticationManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private TwoFactorAuthenticationRepository $repository,
    ) {
        parent::__construct($entityManager, TwoFactorAuthentication::class);
    }

    public function findForUser(User $user): ?TwoFactorAuthentication
    {
        return $this->repository->findOneBy(['authenticatableType' => User::MORPH_CLASS, 'authenticatableId' => $user->getId()]);
    }

    /**
     * Relit la ligne verrouillée en écriture, puis appelle $update dans la même
     * transaction : deux requêtes ne modifient pas la ligne en même temps.
     *
     * @param \Closure(TwoFactorAuthentication): bool $update
     */
    public function updateLocked(TwoFactorAuthentication $auth, \Closure $update): bool
    {
        return $this->entityManager->wrapInTransaction(static function (EntityManagerInterface $entityManager) use ($auth, $update): bool {
            $entityManager->refresh($auth, LockMode::PESSIMISTIC_WRITE);

            return $update($auth);
        });
    }
}
