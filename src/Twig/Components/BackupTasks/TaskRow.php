<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\Tag;
use App\Entity\User;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use App\Security\OwnerVoter;
use App\Service\BackupTaskService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\SecurityBundle\Security;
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
        private readonly BackupTaskManager $backupTaskManager,
        private readonly BackupTaskLogManager $backupTaskLogManager,
        private readonly BackupTaskService $backupTaskService,
    ) {
    }

    /**
     * @return list<Tag>
     */
    public function getTags(): array
    {
        return $this->backupTaskManager->tagsOf($this->task);
    }

    public function getLatestLog(): ?BackupTaskLog
    {
        return $this->backupTaskLogManager->findLatestForTask($this->task);
    }

    public function getRunBlocker(): ?string
    {
        return $this->backupTaskService->getRunBlocker($this->task);
    }

    #[LiveAction]
    public function run(): void
    {
        $this->denyUnlessOwner();
        $blocker = $this->getRunBlocker();
        if (null !== $blocker) {
            $this->toast('error', $this->translator->trans($blocker));

            return;
        }

        $this->backupTaskService->start($this->task);
        $this->emit('backupTaskStatusChanged');
        $this->toast('success', $this->translator->trans('Backup task is running.'));
    }

    #[LiveAction]
    public function togglePause(#[Autowire(service: 'limiter.backup_task_pause')] RateLimiterFactoryInterface $limiter): void
    {
        $this->denyUnlessOwner();
        if (!$this->accepted($limiter)) {
            return;
        }

        $paused = $this->backupTaskService->togglePause($this->task);
        $this->emit('backupTaskStatusChanged');
        $this->toast('success', $this->translator->trans($paused ? 'Backup task has been paused.' : 'Backup task has been resumed.'));
    }

    #[LiveAction]
    public function toggleFavourite(#[Autowire(service: 'limiter.backup_task_favourite')] RateLimiterFactoryInterface $limiter): void
    {
        $this->denyUnlessOwner();
        if (!$this->accepted($limiter)) {
            return;
        }

        $pinned = $this->backupTaskService->toggleFavourite($this->task);
        $this->emit('backupTaskStatusChanged');
        $this->toast('success', $this->translator->trans($pinned ? 'Backup task has been pinned.' : 'Backup task has been unpinned.'));
    }

    #[LiveAction]
    public function regenerateWebhookToken(): void
    {
        $this->denyUnlessOwner();
        $this->backupTaskService->regenerateWebhookToken($this->task);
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
