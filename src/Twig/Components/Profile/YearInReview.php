<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Service\VanguardService;
use App\Service\YearInReviewService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Bilan de l'année du profil (year-in-review-page de Laravel). L'écran d'attente est
 * affiché pendant l'action par data-loading.
 */
#[AsLiveComponent]
final class YearInReview
{
    use DefaultActionTrait;
    use Toasts;

    public function __construct(
        private readonly YearInReviewService $yearInReviewService,
        private readonly VanguardService $vanguardService,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveAction]
    public function generateYearInReviewData(): void
    {
        if (!$this->vanguardService->yearInReviewActive()) {
            $this->toast('error', $this->translator->trans('Sorry! You cannot view your Year in Review at this time. Please check back later.'));

            return;
        }

        $this->yearInReviewService->generate($this->user());
    }

    /**
     * @return array{backup_tasks_created: int, backup_tasks_ran: int, successful_backup_tasks: int, data_amount: string}|null
     */
    public function getData(): ?array
    {
        return $this->yearInReviewService->find($this->user());
    }

    public function getYear(): int
    {
        return $this->yearInReviewService->year();
    }

    public function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Le bilan de l\'année demande un utilisateur connecté.');
        }

        return $user;
    }
}
