<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Service\UserService;
use App\Entity\User;
use App\Mail\EmailFactory;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\BackupCodeEvents;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorCodeEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Suites d'un code 2FA accepté, comme la page two-factor-challenge de Laravel : date et
 * adresse IP du code, mails sur les codes de secours.
 */
final readonly class TwoFactorListener
{
    private const int LOW_RECOVERY_CODES = 3;

    public function __construct(
        private TwoFactorAuthentications $twoFactorAuthentications,
        private UserService $userService,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    #[AsEventListener(event: BackupCodeEvents::VALID)]
    public function onRecoveryCodeUsed(TwoFactorCodeEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        $unused = $this->twoFactorAuthentications->unusedRecoveryCodeCount($user);
        $total = $this->twoFactorAuthentications->recoveryCodeCount($user);
        $this->mailer->send($this->emailFactory->backupCodeConsumed($user, $total, $total - $unused));
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::SUCCESS)]
    public function onSuccess(TwoFactorAuthenticationEvent $event): void
    {
        $user = $event->getToken()->getUser();
        if (!$user instanceof User) {
            return;
        }
        $this->userService->recordTwoFactorLogin($user, $event->getRequest()->getClientIp());

        $unused = $this->twoFactorAuthentications->unusedRecoveryCodeCount($user);
        $session = $event->getRequest()->hasSession() ? $event->getRequest()->getSession() : null;
        $flashes = $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag() : null;
        if (0 === $unused) {
            $this->mailer->send($this->emailFactory->noBackupCodesRemaining($user));
            $flashes?->add('warning', 'You have no unused recovery codes left. Please generate new ones immediately.');
        } elseif ($unused <= self::LOW_RECOVERY_CODES) {
            $this->mailer->send($this->emailFactory->lowBackupCodes($user));
            $flashes?->add('warning', new TranslatableMessage('{count, plural, one {You only have # unused recovery code left.} other {You only have # unused recovery codes left.}} Consider generating new ones.', ['count' => $unused]));
        }
    }
}
