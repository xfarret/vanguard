<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\Script;
use App\Entity\User;
use App\Repository\ScriptRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<Script>
 */
final readonly class ScriptManager extends AbstractManager
{
    public function __construct(
        EntityManagerInterface $entityManager,
        private ScriptRepository $repository,
    ) {
        parent::__construct($entityManager, Script::class);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page): Page
    {
        return $this->repository->paginateForUser($user, $page, $user->getPaginationCount());
    }
}
