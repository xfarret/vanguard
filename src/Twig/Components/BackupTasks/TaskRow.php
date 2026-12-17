<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Backup\ManualRun;
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\Tag;
use App\Entity\User;
use App\Repository\BackupTaskLogRepository;
use App\Repository\BackupTaskRepository;
use App\Repository\TaggableRepository;
use App\Security\OwnerVoter;
use App\Twig\Components\Toasts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Une tâche de la liste avec ses boutons et ses fenêtres (Livewire IndexItem,
 * RunTaskButton, TogglePauseButton, ToggleFavouriteButton, LogModal et WebhookModal). Les
 * sujets Mercure de la tâche redessinent la ligne, puis l'événement backupTaskStatusChanged
 * redessine la liste et l'historique.
 */
#[AsLiveComponent]
final class TaskRow
{
    use DefaultActionTrait;
    use Toasts;

    #[LiveProp]
    public BackupTask $task;

    public function __construct(
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly TaggableRepository $taggables,
        private readonly BackupTaskLogRepository $logs,
        private readonly BackupTaskRepository $tasks,
    ) {
    }

    /**
     * @return list<Tag>
     */
    public function getTags(): array
    {
        return $this->taggables->tagsOf($this->task);
    }

    public function getLatestLog(): ?BackupTaskLog
    {
        return $this->logs->findOneBy(['backupTask' => $this->task], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    /**
     * Raison pour laquelle le bouton de lancement est désactivé (run-task-button.blade.php).
     */
    public function getRunBlocker(): ?string
    {
        return match (true) {
            BackupTask::STATUS_RUNNING === $this->task->getStatus() => 'Task is running',
            $this->task->isPaused() => 'Task is disabled',
            $this->tasks->isAnotherTaskRunningOnSameServer($this->task) => 'Another task is running on the same remote server',
            $this->task->getRemoteServer()?->getMarkedForDeletionAt() instanceof \DateTimeImmutable => 'Remote server is marked for deletion',
            default => null,
        };
    }

    #[LiveAction]
    public function run(ManualRun $manualRun): void
    {
        $this->denyUnlessOwner();
        $blocker = $this->getRunBlocker();
        if (null !== $blocker) {
            $this->toast('error', $this->translator->trans($blocker));

            return;
        }

        $manualRun->start($this->task);
        $this->emit('backupTaskStatusChanged');
        $this->toast('success', $this->translator->trans('Backup task is running.'));
    }

    #[LiveAction]
    public function togglePause(
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
        #[Autowire(service: 'limiter.backup_task_pause')] RateLimiterFactoryInterface $limiter,
    ): void {
        $this->denyUnlessOwner();
        if (!$this->accepted($limiter)) {
            return;
        }

        $paused = $this->task->isPaused();
        $this->task->setPausedAt($paused ? null : $clock->now());
        $entityManager->flush();
        $this->emit('backupTaskStatusChanged');
        $this->toast('success', $this->translator->trans($paused ? 'Backup task has been resumed.' : 'Backup task has been paused.'));
    }

    #[LiveAction]
    public function toggleFavourite(
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
        #[Autowire(service: 'limiter.backup_task_favourite')] RateLimiterFactoryInterface $limiter,
    ): void {
        $this->denyUnlessOwner();
        if (!$this->accepted($limiter)) {
            return;
        }

        $pinned = $this->task->getFavouritedAt() instanceof \DateTimeImmutable;
        $this->task->setFavouritedAt($pinned ? null : $clock->now());
        $entityManager->flush();
        $this->emit('backupTaskStatusChanged');
        $this->toast('success', $this->translator->trans($pinned ? 'Backup task has been unpinned.' : 'Backup task has been pinned.'));
    }

    #[LiveAction]
    public function regenerateWebhookToken(EntityManagerInterface $entityManager): void
    {
        $this->denyUnlessOwner();
        $this->task->setWebhookToken(BackupTask::generateWebhookToken());
        $entityManager->flush();
        $this->toast('success', $this->translator->trans('The specified webhook token was regenerated.'));
    }

    /**
     * Messages Mercure BackupTaskStatusChanged et CreatedBackupTaskLog.
     */
    #[LiveAction]
    public function statusChanged(): void
    {
        $this->emit('backupTaskStatusChanged');
    }

    private function denyUnlessOwner(): void
    {
        if (!$this->security->isGranted(OwnerVoter::UPDATE, $this->task)) {
            throw new AccessDeniedException();
        }
    }

    private function accepted(RateLimiterFactoryInterface $limiter): bool
    {
        $user = $this->security->getUser();
        if ($limiter->create($user instanceof User ? (string) $user->getId() : '')->consume()->isAccepted()) {
            return true;
        }
        $this->toast('error', $this->translator->trans('You are doing this too often.'));

        return false;
    }
}
