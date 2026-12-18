<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Manager\AuditLogManager;
use App\Service\AuditLogService;
use App\Ui\Page;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * Journal d'audit du profil (AuditLogPage de Laravel) : recherche, pagination et détail.
 * L'export est un lien vers ProfileController::exportAuditLogs().
 */
#[AsLiveComponent]
final class AuditLogTable
{
    use DefaultActionTrait;

    public const int PER_PAGE = 10;

    #[LiveProp(writable: true, onUpdated: 'resetPage', url: true)]
    public string $search = '';

    #[LiveProp(writable: true, url: new UrlMapping(as: 'page'))]
    public int $pageNumber = 1;

    #[LiveProp(writable: true)]
    public string $exportFormat = 'csv';

    #[LiveProp]
    public ?int $selectedLogId = null;

    public function __construct(
        private readonly AuditLogManager $auditLogManager,
        private readonly Security $security,
    ) {
    }

    public function resetPage(): void
    {
        $this->pageNumber = 1;
    }

    #[LiveAction]
    public function selectLog(#[LiveArg] int $id): void
    {
        $this->selectedLogId = $id;
    }

    #[LiveAction]
    public function clearSelectedLog(): void
    {
        $this->selectedLogId = null;
    }

    public function hasAuditLogs(): bool
    {
        return $this->auditLogManager->existsForUser($this->user());
    }

    /**
     * @return Page<mixed>
     */
    public function getPage(): Page
    {
        return $this->auditLogManager->paginateForUser($this->user(), $this->search, $this->pageNumber, self::PER_PAGE);
    }

    public function getSelectedLog(): ?AuditLog
    {
        return null === $this->selectedLogId ? null : $this->auditLogManager->findOneForUser($this->selectedLogId, $this->user());
    }

    /**
     * @return array<string, mixed>
     */
    public function getSelectedChanges(): array
    {
        $log = $this->getSelectedLog();

        return $log instanceof \App\Entity\AuditLog ? AuditLogService::changes($log) : [];
    }

    public function getExportFormat(): string
    {
        return \in_array($this->exportFormat, AuditLogService::EXPORT_FORMATS, true) ? $this->exportFormat : 'csv';
    }

    public function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Le journal d\'audit demande un utilisateur connecté.');
        }

        return $user;
    }
}
