<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\RemoteServer;
use App\Entity\User;
use App\Repository\RemoteServerRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<RemoteServer>
 */
final readonly class RemoteServerManager extends AbstractManager
{
    use OwnedByUserManagerTrait;

    public function __construct(
        EntityManagerInterface $entityManager,
        private RemoteServerRepository $repository,
    ) {
        parent::__construct($entityManager, RemoteServer::class);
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

    /**
     * Premier serveur qui n'est pas marqué pour suppression.
     */
    public function findFirstActiveForUser(User $user): ?RemoteServer
    {
        return $this->repository->findOneBy(['user' => $user, 'markedForDeletionAt' => null], ['id' => 'ASC']);
    }

    public function findOneForUser(int $id, User $user): ?RemoteServer
    {
        return $this->repository->findOneBy(['id' => $id, 'user' => $user]);
    }

    /**
     * @return list<RemoteServer> de tous les utilisateurs, par identifiant
     */
    public function findAll(): array
    {
        return $this->repository->findBy([], ['id' => 'ASC']);
    }
}
