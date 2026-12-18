<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Service\QuietModeService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Mode silencieux du profil (quiet-mode-manager de Laravel).
 */
#[AsLiveComponent]
final class QuietModeManager
{
    use DefaultActionTrait;
    use Toasts;

    #[LiveProp(writable: true)]
    public ?string $quietUntilDate = null;

    #[LiveProp(writable: true)]
    public bool $isFaqOpen = false;

    #[LiveProp]
    public ?string $error = null;

    public function __construct(
        private readonly QuietModeService $quietModeService,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function mount(): void
    {
        $this->quietUntilDate = $this->user()->getQuietUntil()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
    }

    #[LiveAction]
    public function selectSuggestedDate(#[LiveArg] int $days): void
    {
        $this->quietUntilDate = $this->quietModeService->suggestedDate($days);
    }

    #[LiveAction]
    public function enableQuietMode(): void
    {
        $error = $this->quietModeService->validate($this->quietUntilDate);
        $this->error = null === $error ? null : $this->translator->trans($error);
        if (null !== $error || null === $this->quietUntilDate) {
            return;
        }

        $day = $this->quietModeService->enable($this->user(), $this->quietUntilDate);
        $this->toast('success', $this->translator->trans('Shh... Quiet Mode activated! You\'ll have peace until {date}.', ['date' => $day->format('l, F j')]));
    }

    #[LiveAction]
    public function disableQuietMode(): void
    {
        $this->quietModeService->disable($this->user());
        $this->quietUntilDate = null;
        $this->error = null;
        $this->toast('success', $this->translator->trans('Welcome back! Quiet Mode is now off.'));
    }

    #[LiveAction]
    public function toggleFaq(): void
    {
        $this->isFaqOpen = !$this->isFaqOpen;
    }

    public function isQuietModeActive(): bool
    {
        return $this->quietModeService->isActive($this->user());
    }

    public function getDaysLeft(): int
    {
        return $this->quietModeService->daysLeft($this->user());
    }

    public function getFriendlyEndDate(): string
    {
        $quietUntil = $this->user()->getQuietUntil();

        return $quietUntil instanceof \DateTimeImmutable ? QuietModeService::friendlyEndDate($quietUntil, $this->user()) : '';
    }

    public function getTomorrow(): string
    {
        return $this->quietModeService->tomorrow();
    }

    /**
     * @return array<int, string>
     */
    public function getSuggestedDays(): array
    {
        return QuietModeService::SUGGESTED_DAYS;
    }

    private function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Le mode silencieux demande un utilisateur connecté.');
        }

        return $user;
    }
}
