<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\NotificationStream;
use App\Entity\User;
use App\Repository\BackupTaskNotificationStreamRepository;
use App\Repository\NotificationStreamRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<NotificationStream>
 */
final readonly class NotificationStreamManager extends AbstractManager
{
    use OwnedByUserManagerTrait;

    public function __construct(
        EntityManagerInterface $entityManager,
        private NotificationStreamRepository $repository,
        private BackupTaskNotificationStreamRepository $links,
    ) {
        parent::__construct($entityManager, NotificationStream::class);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, int $page): Page
    {
        return $this->repository->paginateForUser($user, $page, $user->getPaginationCount());
    }

    /**
     * @param list<NotificationStream> $streams
     *
     * @return array<int, int> identifiant du flux => nombre de tâches
     */
    public function countTasksPerStream(array $streams): array
    {
        return $this->links->countTasksPerStream($streams);
    }
}
