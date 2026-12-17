<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\User;
use App\Manager\BackupTaskLogManager;
use App\Security\OwnerVoter;
use App\Twig\Components\Toasts;
use App\Ui\Page;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * Journaux terminés des tâches de l'utilisateur, avec la suppression d'un journal ou de tous
 * (Livewire BackupTaskHistoryTable, BackupTaskHistoryItem, ClearLogButton et
 * DeleteBackupTaskLogButton).
 */
#[AsLiveComponent]
final class HistoryTable
{
    use DefaultActionTrait;
    use Toasts;

    private const int PER_PAGE = 10;

    #[LiveProp(writable: true, url: new UrlMapping(as: 'backup-task-logs'))]
    public int $pageNumber = 1;

    public function __construct(
        private readonly Security $security,
        private readonly BackupTaskLogManager $backupTaskLogManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveListener('backupTaskStatusChanged')]
    public function refresh(): void
    {
    }

    /**
     * @return Page<mixed>
     */
    public function getPage(): Page
    {
        return $this->backupTaskLogManager->paginateFinishedForUser($this->user(), $this->pageNumber, self::PER_PAGE);
    }

    public function hasLogs(): bool
    {
        return $this->backupTaskLogManager->existsForUser($this->user());
    }

    #[LiveAction]
    public function delete(#[LiveArg] int $id): void
    {
        $log = $this->backupTaskLogManager->find($id);
        if (null === $log || !$this->security->isGranted(OwnerVoter::FORCE_DELETE, $log->getBackupTask())) {
            throw new AccessDeniedException();
        }
        $this->backupTaskLogManager->remove($log);
        $this->toast('success', $this->translator->trans('Backup task log has been removed.'));
    }

    #[LiveAction]
    public function clearAll(): void
    {
        $this->backupTaskLogManager->removeAllForUser($this->user());
        $this->pageNumber = 1;
        $this->dispatchBrowserEvent('close-modal', ['name' => 'clear-all-backup-task-logs']);
        $this->toast('success', $this->translator->trans('All your backup task logs have been removed.'));
    }

    private function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('L\'historique demande un utilisateur connecté.');
        }

        return $user;
    }
}
