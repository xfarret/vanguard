<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\Trusted\TrustedDeviceManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Appareil de confiance de scheb, avec les règles de EnforceTwoFactor : le code est
 * redemandé si l'adresse IP change de réseau (deux premiers octets) ou si le dernier code
 * date de plus de 60 jours.
 */
final readonly class TrustedDeviceManager implements TrustedDeviceManagerInterface
{
    private const string MAXIMUM_AGE = '-60 days';

    public function __construct(
        #[Autowire(service: 'scheb_two_factor.default_trusted_device_manager')]
        private TrustedDeviceManagerInterface $inner,
        private RequestStack $requestStack,
        private ClockInterface $clock,
    ) {
    }

    public function canSetTrustedDevice(object $user, Request $request, string $firewallName): bool
    {
        return $this->inner->canSetTrustedDevice($user, $request, $firewallName);
    }

    public function addTrustedDevice(object $user, string $firewallName): void
    {
        $this->inner->addTrustedDevice($user, $firewallName);
    }

    public function isTrustedDevice(object $user, string $firewallName): bool
    {
        return $this->inner->isTrustedDevice($user, $firewallName)
            && $user instanceof User
            && !$this->isHighRisk($user, $this->requestStack->getMainRequest()?->getClientIp());
    }

    private function isHighRisk(User $user, ?string $currentIp): bool
    {
        $lastIp = $user->getLastTwoFactorIp();
        if ($currentIp !== $lastIp && self::isDifferentNetwork($currentIp, $lastIp)) {
            return true;
        }
        $lastAt = $user->getLastTwoFactorAt();

        return !$lastAt instanceof \DateTimeImmutable || $lastAt < $this->clock->now()->modify(self::MAXIMUM_AGE);
    }

    private static function isDifferentNetwork(?string $currentIp, ?string $lastIp): bool
    {
        if (null === $currentIp || null === $lastIp || '' === $currentIp || '' === $lastIp) {
            return true;
        }
        $current = explode('.', $currentIp);
        $last = explode('.', $lastIp);
        if (\count($current) < 2 || \count($last) < 2) {
            return true;
        }

        return $current[0].'.'.$current[1] !== $last[0].'.'.$last[1];
    }
}
