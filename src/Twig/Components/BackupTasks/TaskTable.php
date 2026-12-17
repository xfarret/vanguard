<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\Tag;
use App\Entity\User;
use App\Manager\BackupTaskManager;
use App\Manager\TagManager;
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

    #[LiveProp(writable: true, url: true, onUpdated: 'resetPage')]
    public string $search = '';

    #[LiveProp(writable: true, url: true, onUpdated: 'resetPage')]
    public string $status = '';

    #[LiveProp(writable: true, url: true, onUpdated: 'resetPage')]
    public ?int $selectedTag = null;

    #[LiveProp(writable: true, url: new UrlMapping(as: 'backup-tasks'))]
    public int $pageNumber = 1;

    public function __construct(
        private readonly BackupTaskManager $backupTaskManager,
        private readonly TagManager $tagManager,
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
        return $this->backupTaskManager->existsForUser($this->user());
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
        return $this->tagManager->findForUser($this->user());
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
        $status = \in_array($this->status, self::STATUSES, true) ? $this->status : null;

        return $this->backupTaskManager->paginateForUser($this->user(), $this->search, $status, $this->selectedTag, $this->pageNumber);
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
