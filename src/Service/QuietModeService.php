<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Manager\UserManager;
use Symfony\Component\Clock\ClockInterface;

/**
 * Mode silencieux du profil (quiet-mode-manager de Laravel). Comme Laravel, les dates sont
 * en UTC : la fin est le dernier instant du jour choisi.
 */
readonly class QuietModeService
{
    /**
     * Durées proposées : nombre de jours => libellé.
     */
    public const array SUGGESTED_DAYS = [7 => '1 week', 14 => '2 weeks', 30 => '1 month'];

    public function __construct(
        private UserManager $userManager,
        private ClockInterface $clock,
    ) {
    }

    public function isActive(User $user): bool
    {
        $quietUntil = $user->getQuietUntil();

        return $quietUntil instanceof \DateTimeImmutable && $quietUntil > $this->clock->now();
    }

    /**
     * Jours entiers restants (daysLeft()), 0 le dernier jour.
     */
    public function daysLeft(User $user): int
    {
        $quietUntil = $user->getQuietUntil();
        if (!$quietUntil instanceof \DateTimeImmutable || !$this->isActive($user)) {
            return 0;
        }

        return intdiv($quietUntil->getTimestamp() - $this->clock->now()->getTimestamp(), 86400);
    }

    /**
     * Jour à saisir pour une durée proposée (selectSuggestedDate()), au format AAAA-MM-JJ.
     */
    public function suggestedDate(int $days): string
    {
        return $this->today()->modify(\sprintf('+%d days', $days))->format('Y-m-d');
    }

    public function tomorrow(): string
    {
        return $this->today()->modify('+1 day')->format('Y-m-d');
    }

    /**
     * Message d'erreur du jour saisi, ou null s'il convient (règle required|date|after:today).
     */
    public function validate(?string $date): ?string
    {
        if (null === $date || '' === trim($date)) {
            return 'Please specify the duration for which notifications should be silenced.';
        }
        $day = self::parse($date);
        if (!$day instanceof \DateTimeImmutable) {
            return 'The quiet until date field must be a valid date.';
        }

        return $day > $this->today() ? null : 'The quiet mode end date must be after today.';
    }

    /**
     * Active le mode silencieux jusqu'à la fin du jour, déjà validé par validate().
     */
    public function enable(User $user, string $date): \DateTimeImmutable
    {
        $day = self::parse($date) ?? throw new \InvalidArgumentException(\sprintf('Invalid quiet mode date "%s".', $date));
        $user->setQuietUntil($day->setTime(23, 59, 59));
        $this->userManager->flush();

        return $day;
    }

    public function disable(User $user): void
    {
        $user->setQuietUntil(null);
        $this->userManager->flush();
    }

    /**
     * Fin du mode silencieux dans la langue de l'utilisateur, « dddd, MMMM Do » de Carbon.
     */
    public static function friendlyEndDate(\DateTimeImmutable $quietUntil, User $user): string
    {
        $formatter = new \IntlDateFormatter($user->getInterfaceLanguage(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, 'EEEE, MMMM');
        $ordinal = new \NumberFormatter($user->getInterfaceLanguage(), \NumberFormatter::ORDINAL);

        return $formatter->format($quietUntil).' '.$ordinal->format((int) $quietUntil->setTimezone(new \DateTimeZone('UTC'))->format('j'));
    }

    private function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
    }

    private static function parse(string $date): ?\DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($date), new \DateTimeZone('UTC'));
        if (false === $day || $day->format('Y-m-d') !== trim($date)) {
            return null;
        }

        return $day;
    }
}
