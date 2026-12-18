<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Entity\UserSuspension;
use App\Mail\EmailFactory;
use App\Manager\UserSuspensionManager;
use App\Security\AdminVoter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;

readonly class UserSuspensionService
{
    /**
     * Motifs proposés aux administrateurs (config/suspensions.php de Laravel).
     */
    public const array REASONS = [
        'Suspicious Account Activity',
        'Bot',
        'Violation of Terms of Service',
        'Harassment',
        'Hate Speech',
        'Inappropriate Content',
        'Fraudulent Activity',
        'Threats or Violence',
    ];

    public function __construct(
        private UserSuspensionManager $userSuspensionManager,
        private AdminVoter $adminVoter,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
        private ClockInterface $clock,
    ) {
    }

    public function isSuspended(User $user): bool
    {
        return $this->userSuspensionManager->hasSuspendedAccount($user);
    }

    /**
     * Suspension sans date de fin.
     */
    public function suspend(User $user, string $reason, ?string $privateNote = null): UserSuspension
    {
        $suspension = new UserSuspension()
            ->setUser($user)
            ->setSuspendedAt($this->clock->now())
            ->setSuspendedReason($reason)
            ->setPrivateNote($privateNote);
        $this->userSuspensionManager->save($suspension);

        return $suspension;
    }

    /**
     * Lève la suspension, et prévient l'utilisateur quand l'administrateur l'a demandé.
     */
    public function lift(UserSuspension $suspension): void
    {
        if ($suspension->getNotifyUserUponSuspensionBeingLiftedAt() instanceof \DateTimeImmutable) {
            $this->mailer->send($this->emailFactory->suspensionLifted($suspension->getUser()));
        }
        $suspension->setLiftedAt($this->clock->now());
        $this->userSuspensionManager->flush();
    }

    /**
     * Suspension décidée par un administrateur (SuspendUserModal::suspendUser()). Refusée,
     * avec null, pour un administrateur ou un compte déjà suspendu. Sans date de fin, la
     * suspension est définitive. L'utilisateur est prévenu de la levée à la date de fin
     * quand l'administrateur le demande.
     */
    public function suspendByAdmin(User $user, User $admin, string $reason, ?\DateTimeImmutable $until, ?string $privateNote, bool $notifyWhenLifted): ?UserSuspension
    {
        if ($this->adminVoter->isAdmin($user) || $this->isSuspended($user)) {
            return null;
        }

        $suspension = new UserSuspension()
            ->setUser($user)
            ->setAdmin($admin)
            ->setSuspendedAt($this->clock->now())
            ->setSuspendedUntil($until)
            ->setSuspendedReason($reason)
            ->setPrivateNote($privateNote)
            ->setNotifyUserUponSuspensionBeingLiftedAt($notifyWhenLifted ? $until : null);
        $this->userSuspensionManager->save($suspension);

        return $suspension;
    }

    /**
     * Levée par un administrateur (UnsuspendUserModal::unsuspendUser()), sans mail, comme
     * dans Laravel. Faux si le compte n'est pas suspendu.
     */
    public function liftByAdmin(User $user, User $admin, ?string $note): bool
    {
        $suspension = $this->userSuspensionManager->findActiveForUser($user);
        if (!$suspension instanceof \App\Entity\UserSuspension) {
            return false;
        }

        $suspension->setLiftedAt($this->clock->now())
            ->setLiftedByAdmin($admin)
            ->setUnsuspensionNote($note);
        $this->userSuspensionManager->flush();

        return true;
    }
}
