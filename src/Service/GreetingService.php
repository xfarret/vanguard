<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Salutation du tableau de bord selon l'heure ou le jour férié (GreetingService de Laravel).
 */
readonly class GreetingService
{
    private const array HOLIDAYS = [
        '01-01' => 'Happy New Year',
        '04-01' => "Happy April Fools' Day",
        '12-25' => 'Merry Christmas',
        '12-26' => 'Happy Boxing Day',
        '10-31' => 'Happy Halloween',
    ];

    public function __construct(
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    public function greeting(string $timezone = 'UTC'): string
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone($timezone));
        $hour = (int) $now->format('G');

        return $this->translator->trans(self::HOLIDAYS[$now->format('m-d')] ?? match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default => 'Good evening',
        });
    }
}
