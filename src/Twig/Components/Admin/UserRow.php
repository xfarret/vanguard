<?php

declare(strict_types=1);

namespace App\Twig\Components\Admin;

use App\Entity\User;
use App\Entity\UserSuspension;
use App\Manager\UserSuspensionManager;
use App\Security\AdminVoter;
use App\Service\UserSuspensionService;
use App\Twig\Components\Toasts;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\ValidatableComponentTrait;

/**
 * Ligne de la liste des utilisateurs (Admin/User/UserRow), avec les modales de suspension,
 * de levée et d'historique (SuspendUserModal, UnsuspendUserModal, SuspensionHistoryModal).
 */
#[AsLiveComponent]
final class UserRow
{
    use DefaultActionTrait;
    use Toasts;
    use ValidatableComponentTrait;

    #[LiveProp]
    public User $user;

    #[LiveProp(writable: true)]
    #[Assert\NotBlank(message: 'Please specify a reason.')]
    #[Assert\Choice(choices: UserSuspensionService::REASONS, message: 'Please select a valid reason.')]
    public string $suspensionReason = '';

    #[LiveProp(writable: true, onUpdated: 'permanentlySuspendUpdated')]
    public bool $permanentlySuspend = false;

    #[LiveProp(writable: true)]
    public string $suspendUntil = '';

    #[LiveProp(writable: true)]
    public ?string $privateNote = null;

    #[LiveProp(writable: true)]
    public bool $notifyUserWhenSuspensionHasBeenLifted = false;

    #[LiveProp(writable: true)]
    public ?string $unsuspensionNote = null;

    public function __construct(
        private readonly Security $security,
        private readonly AdminVoter $adminVoter,
        private readonly UserSuspensionService $userSuspensionService,
        private readonly UserSuspensionManager $userSuspensionManager,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function mount(User $user): void
    {
        $this->user = $user;
        $this->suspendUntil = $this->tomorrow();
    }

    #[PreReRender]
    public function denyNonAdministrators(): void
    {
        if (!$this->security->isGranted(AdminVoter::ROLE)) {
            throw new NotFoundHttpException();
        }
    }

    /**
     * @return list<string>
     */
    public function getReasons(): array
    {
        return UserSuspensionService::REASONS;
    }

    public function isAdmin(): bool
    {
        return $this->adminVoter->isAdmin($this->user);
    }

    public function isSuspended(): bool
    {
        return $this->userSuspensionService->isSuspended($this->user);
    }

    public function getActiveSuspension(): ?UserSuspension
    {
        return $this->userSuspensionManager->findActiveForUser($this->user);
    }

    /**
     * @return list<UserSuspension>
     */
    public function getSuspensions(): array
    {
        return $this->userSuspensionManager->findForUser($this->user);
    }

    /**
     * Repasser en suspension temporaire propose demain si aucune date n'est saisie.
     */
    public function permanentlySuspendUpdated(): void
    {
        if (!$this->permanentlySuspend && \in_array($this->suspendUntil, ['', '0'], true)) {
            $this->suspendUntil = $this->tomorrow();
        }
    }

    #[Assert\Callback]
    public function validateSuspendUntil(ExecutionContextInterface $context): void
    {
        if ($this->permanentlySuspend) {
            return;
        }
        if ('' === $this->suspendUntil) {
            $context->buildViolation('Please specify an end date for the suspension.')->atPath('suspendUntil')->addViolation();

            return;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->suspendUntil, new \DateTimeZone('UTC'));
        if (false === $date || $date->format('Y-m-d') !== $this->suspendUntil) {
            $context->buildViolation('This value is not a valid date.')->atPath('suspendUntil')->addViolation();
        } elseif ($date < $this->today()) {
            $context->buildViolation('The suspension end date must be today or in the future.')->atPath('suspendUntil')->addViolation();
        }
    }

    #[LiveAction]
    public function suspend(): void
    {
        $this->denyNonAdministrators();
        $admin = $this->admin();
        if ($this->isAdmin() || $this->isSuspended()) {
            $this->logger->info('[SUSPENSION] Unable to suspend user.');
            $this->toast('error', $this->translator->trans('Unable to suspend user.'));
            $this->dispatchBrowserEvent('close-modal', ['name' => 'suspend-user-modal-'.$this->user->getId()]);

            return;
        }

        $this->validate();
        $until = $this->permanentlySuspend ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $this->suspendUntil, new \DateTimeZone('UTC'));
        $this->userSuspensionService->suspendByAdmin(
            $this->user,
            $admin,
            $this->suspensionReason,
            false === $until ? null : $until,
            '' === $this->privateNote ? null : $this->privateNote,
            $this->notifyUserWhenSuspensionHasBeenLifted && !$this->permanentlySuspend,
        );

        $this->suspensionReason = '';
        $this->permanentlySuspend = false;
        $this->suspendUntil = $this->tomorrow();
        $this->privateNote = null;
        $this->notifyUserWhenSuspensionHasBeenLifted = false;
        $this->clearValidation();
        $this->toast('success', $this->translator->trans('User has been suspended.'));
        $this->dispatchBrowserEvent('close-modal', ['name' => 'suspend-user-modal-'.$this->user->getId()]);
    }

    #[LiveAction]
    public function unsuspend(): void
    {
        $this->denyNonAdministrators();
        $closeModal = ['name' => 'unsuspend-user-modal-'.$this->user->getId()];
        if (!$this->userSuspensionService->liftByAdmin($this->user, $this->admin(), '' === $this->unsuspensionNote ? null : $this->unsuspensionNote)) {
            $this->logger->info('[UNSUSPENSION] Unable to unsuspend user - not currently suspended.');
            $this->toast('error', $this->translator->trans('Unable to unsuspend user - not currently suspended.'));
            $this->dispatchBrowserEvent('close-modal', $closeModal);

            return;
        }

        $this->logger->info('[UNSUSPENSION] User unsuspended successfully.', ['user_id' => $this->user->getId()]);
        $this->unsuspensionNote = null;
        $this->toast('success', $this->translator->trans('User has been unsuspended successfully.'));
        $this->dispatchBrowserEvent('close-modal', $closeModal);
    }

    private function admin(): User
    {
        $admin = $this->security->getUser();
        if (!$admin instanceof User) {
            throw new NotFoundHttpException();
        }

        return $admin;
    }

    private function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
    }

    private function tomorrow(): string
    {
        return $this->today()->modify('+1 day')->format('Y-m-d');
    }
}
