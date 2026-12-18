<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\Http\Authenticator\Passport\Credentials\TwoFactorCodeCredentials;
use Scheb\TwoFactorBundle\Security\Http\EventListener\CheckBackupCodeListener;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Cinq codes faux par minute et par utilisateur, puis refus (page two-factor-challenge de
 * Laravel). scheb/2fa ne limite pas les essais.
 */
final readonly class TwoFactorThrottle
{
    public function __construct(
        #[Autowire(service: 'limiter.two_factor')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[AsEventListener(priority: CheckBackupCodeListener::LISTENER_PRIORITY + 1)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        if (!$passport->hasBadge(TwoFactorCodeCredentials::class)) {
            return;
        }
        $limit = $this->limiter->create($this->key($passport->getUser()))->consume(0);
        if (0 === $limit->getRemainingTokens()) {
            $seconds = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            throw new CustomUserMessageAuthenticationException('Too many attempts. Please try again in %seconds% seconds.', ['%seconds%' => $seconds]);
        }
    }

    #[AsEventListener]
    public function onFailure(LoginFailureEvent $event): void
    {
        $passport = $event->getPassport();
        if ($passport instanceof \Symfony\Component\Security\Http\Authenticator\Passport\Passport && $passport->hasBadge(TwoFactorCodeCredentials::class)) {
            $this->limiter->create($this->key($passport->getUser()))->consume();
        }
    }

    #[AsEventListener]
    public function onSuccess(LoginSuccessEvent $event): void
    {
        if ($event->getPassport()->hasBadge(TwoFactorCodeCredentials::class)) {
            $this->limiter->create($this->key($event->getUser()))->reset();
        }
    }

    private function key(object $user): string
    {
        return $user instanceof User ? (string) $user->getId() : $user::class;
    }
}
