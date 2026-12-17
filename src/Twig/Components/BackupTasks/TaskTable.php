<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\Tag;
use App\Entity\Taggable;
use App\Entity\User;
use App\Repository\BackupTaskRepository;
use App\Repository\TagRepository;
use App\Twig\Components\Toasts;
use App\Ui\Page;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * Liste des tâches avec ses filtres, gardés dans l'adresse (Livewire IndexTable). Les
 * tâches épinglées viennent en premier.
 */
#[AsLiveComponent]
final class TaskTable
{
    use DefaultActionTrait;
    use Toasts;

    public const array STATUSES = [BackupTask::STATUS_RUNNING, BackupTask::STATUS_READY];

    #[LiveProp(writable: true, onUpdated: 'resetPage', url: true)]
    public string $search = '';

    #[LiveProp(writable: true, onUpdated: 'resetPage', url: true)]
    public string $status = '';

    #[LiveProp(writable: true, onUpdated: 'resetPage', url: true)]
    public ?int $selectedTag = null;

    #[LiveProp(writable: true, url: new UrlMapping(as: 'backup-tasks'))]
    public int $pageNumber = 1;

    public function __construct(
        private readonly BackupTaskRepository $tasks,
        private readonly TagRepository $tagRepository,
        private readonly Security $security,
    ) {
    }

    public function resetPage(): void
    {
        $this->pageNumber = 1;
    }

    /**
     * Le statut d'une ligne a changé : l'ordre et le filtre de statut peuvent changer aussi.
     */
    #[LiveListener('backupTaskStatusChanged')]
    public function refresh(): void
    {
    }

    #[LiveAction]
    public function resetFilters(TranslatorInterface $translator): void
    {
        $this->search = '';
        $this->status = '';
        $this->selectedTag = null;
        $this->pageNumber = 1;
        $this->toast('info', $translator->trans('Cleared your Backup Tasks filter.'));
    }

    public function hasTasks(): bool
    {
        return $this->tasks->count(['user' => $this->user()]) > 0;
    }

    public function hasFilters(): bool
    {
        return '' !== $this->search || '' !== $this->status || null !== $this->selectedTag;
    }

    /**
     * @return list<Tag>
     */
    public function getTags(): array
    {
        return $this->tagRepository->findBy(['user' => $this->user()], ['label' => 'ASC']);
    }

    public function getSelectedTagLabel(): string
    {
        foreach ($this->getTags() as $tag) {
            if ($tag->getId() === $this->selectedTag) {
                return $tag->getLabel();
            }
        }

        return '';
    }

    /**
     * @return Page<mixed>
     */
    public function getPage(): Page
    {
        $user = $this->user();
        $query = $this->tasks->createQueryBuilder('t')
            ->addSelect('CASE WHEN t.favouritedAt IS NULL THEN 1 ELSE 0 END AS HIDDEN unpinned')
            ->andWhere('t.user = :user')
            ->setParameter('user', $user)
            ->orderBy('unpinned', \SortDirection::Ascending)
            ->addOrderBy('t.favouritedAt', \SortDirection::Descending)
            ->addOrderBy('t.id', \SortDirection::Descending);
        if (null !== $this->selectedTag) {
            $query->andWhere('EXISTS (SELECT 1 FROM '.Taggable::class.' link WHERE link.taggableType = :taggableType AND link.taggableId = t.id AND IDENTITY(link.tag) = :tag)')
                ->setParameter('taggableType', Taggable::TYPE_BACKUP_TASK)
                ->setParameter('tag', $this->selectedTag);
        }
        if (\in_array($this->status, self::STATUSES, true)) {
            $query->andWhere('t.status = :status')->setParameter('status', $this->status);
        }
        if ('' !== $this->search) {
            $query->andWhere('LOWER(t.label) LIKE :search')->setParameter('search', '%'.mb_strtolower($this->search).'%');
        }

        return Page::fromQuery($query, $this->pageNumber, $user->getPaginationCount(), 'backup-tasks');
    }

    /**
     * Paramètres des liens de pagination : les filtres en cours.
     *
     * @return array<string, string|int>
     */
    public function getQueryParameters(): array
    {
        return array_filter(['search' => $this->search, 'status' => $this->status, 'selectedTag' => $this->selectedTag ?? '']);
    }

    private function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La liste des tâches demande un utilisateur connecté.');
        }

        return $user;
    }
}
