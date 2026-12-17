<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTaskLog;
use App\Entity\User;
use App\Repository\BackupTaskLogRepository;
use App\Security\OwnerVoter;
use App\Twig\Components\Toasts;
use App\Ui\Page;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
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
        private readonly BackupTaskLogRepository $logs,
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
        return Page::fromQuery($this->finishedLogs(), $this->pageNumber, self::PER_PAGE, 'backup-task-logs');
    }

    public function hasLogs(): bool
    {
        return (int) $this->userLogs()->select('COUNT(l.id)')->getQuery()->getSingleScalarResult() > 0;
    }

    #[LiveAction]
    public function delete(#[LiveArg] int $id, EntityManagerInterface $entityManager): void
    {
        $log = $this->logs->find($id);
        if (!$log instanceof BackupTaskLog || !$this->security->isGranted(OwnerVoter::FORCE_DELETE, $log->getBackupTask())) {
            throw new AccessDeniedException();
        }
        $entityManager->remove($log);
        $entityManager->flush();
        $this->toast('success', $this->translator->trans('Backup task log has been removed.'));
    }

    #[LiveAction]
    public function clearAll(): void
    {
        $ids = array_column($this->userLogs()->select('l.id')->getQuery()->getScalarResult(), 'id');
        if ([] !== $ids) {
            $this->logs->createQueryBuilder('l')->delete()->where('l.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->execute();
        }
        $this->pageNumber = 1;
        $this->dispatchBrowserEvent('close-modal', ['name' => 'clear-all-backup-task-logs']);
        $this->toast('success', $this->translator->trans('All your backup task logs have been removed.'));
    }

    private function finishedLogs(): QueryBuilder
    {
        return $this->userLogs()
            ->addSelect('t', 'd')
            ->join('t.backupDestination', 'd')
            ->andWhere('l.finishedAt IS NOT NULL')
            ->orderBy('l.createdAt', \SortDirection::Descending)
            ->addOrderBy('l.id', \SortDirection::Descending);
    }

    private function userLogs(): QueryBuilder
    {
        return $this->logs->createQueryBuilder('l')
            ->join('l.backupTask', 't')
            ->andWhere('t.user = :user')
            ->setParameter('user', $this->user());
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
