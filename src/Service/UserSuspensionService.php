<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Entity\UserSuspension;
use App\Mail\EmailFactory;
use App\Manager\UserSuspensionManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;

readonly class UserSuspensionService
{
    public function __construct(
        private UserSuspensionManager $userSuspensionManager,
        private MailerInterface $mailer,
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
        if (null !== $suspension->getNotifyUserUponSuspensionBeingLiftedAt()) {
            $this->mailer->send(EmailFactory::suspensionLifted($suspension->getUser()));
        }
        $suspension->setLiftedAt($this->clock->now());
        $this->userSuspensionManager->flush();
    }
}
