<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\Tag;
use App\Entity\User;
use App\Repository\TagRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<Tag>
 */
final readonly class TagManager extends AbstractManager
{
    use OwnedByUserManagerTrait;

    public function __construct(
        EntityManagerInterface $entityManager,
        private TagRepository $repository,
    ) {
        parent::__construct($entityManager, Tag::class);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page): Page
    {
        return $this->repository->paginateForUser($user, $page, $user->getPaginationCount());
    }

    /**
     * @return list<Tag> par libellé
     */
    public function findForUser(User $user): array
    {
        return $this->repository->findBy(['user' => $user], ['label' => 'ASC']);
    }
}
