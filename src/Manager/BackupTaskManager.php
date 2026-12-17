<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Entity\Script;
use App\Entity\Tag;
use App\Entity\User;
use App\Repository\BackupTaskRepository;
use App\Repository\TaggableRepository;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @extends AbstractManager<BackupTask>
 */
final readonly class BackupTaskManager extends AbstractManager
{
    use OwnedByUserManagerTrait;

    public function __construct(
        EntityManagerInterface $entityManager,
        private BackupTaskRepository $repository,
        private TaggableRepository $taggables,
    ) {
        parent::__construct($entityManager, BackupTask::class);
    }

    public function findOneForUser(int $id, User $user): ?BackupTask
    {
        return $this->repository->findOneBy(['id' => $id, 'user' => $user]);
    }

    /**
     * @return list<BackupTask> par libellé
     */
    public function findForUser(User $user): array
    {
        return $this->repository->findBy(['user' => $user], ['label' => 'ASC']);
    }

    /**
     * @return list<BackupTask> tâches qui ne sont pas en pause
     */
    public function findNotPausedForUser(User $user): array
    {
        return $this->repository->findBy(['user' => $user, 'pausedAt' => null], ['id' => 'ASC']);
    }

    /**
     * @return list<BackupTask> par libellé
     */
    public function findForServer(RemoteServer $server): array
    {
        return $this->repository->findBy(['remoteServer' => $server], ['label' => 'ASC']);
    }

    /**
     * @return list<BackupTask>
     */
    public function findWithScript(Script $script): array
    {
        return $this->repository->findWithScript($script);
    }

    public function existsForUser(User $user): bool
    {
        return null !== $this->repository->findOneBy(['user' => $user]);
    }

    /**
     * @return Page<mixed>
     */
    public function paginateForUser(User $user, string $search, ?string $status, ?int $tagId, int $page): Page
    {
        return $this->repository->paginateForUser($user, $search, $status, $tagId, $page, $user->getPaginationCount());
    }

    /**
     * @return array<string, int> type => nombre
     */
    public function countByTypeForUser(User $user): array
    {
        return $this->repository->countByTypeForUser($user);
    }

    public function isAnotherTaskRunningOnSameServer(BackupTask $task): bool
    {
        return $this->repository->isAnotherTaskRunningOnSameServer($task);
    }

    /**
     * @return list<Tag>
     */
    public function tagsOf(BackupTask $task): array
    {
        return $this->taggables->tagsOf($task);
    }

    /**
     * La tâche doit déjà avoir un identifiant.
     *
     * @param iterable<Tag> $tags
     */
    public function syncTags(BackupTask $task, iterable $tags): void
    {
        $this->taggables->sync($task, $tags);
    }

    public function countCreatedForUserSince(User $user, \DateTimeImmutable $since): int
    {
        return $this->repository->countCreatedForUserSince($user, $since);
    }

    public function countPausedForUser(User $user): int
    {
        return $this->repository->countPausedForUser($user);
    }

    public function countReadyForUser(User $user): int
    {
        return $this->repository->count(['user' => $user, 'status' => BackupTask::STATUS_READY]);
    }

    /**
     * @return list<BackupTask> tâches qui ne sont pas en pause, de tous les utilisateurs
     */
    public function findNotPaused(): array
    {
        return $this->repository->findBy(['pausedAt' => null], ['id' => 'ASC']);
    }

    /**
     * @return list<BackupTask>
     */
    public function findSchedulable(): array
    {
        return $this->repository->findSchedulable();
    }

    /**
     * @return list<BackupTask>
     */
    public function findRunningWithoutUpdateSince(\DateTimeImmutable $before): array
    {
        return $this->repository->findRunningWithoutUpdateSince($before);
    }

    public function countAll(): int
    {
        return $this->repository->count();
    }
}
