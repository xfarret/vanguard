<?php

declare(strict_types=1);

namespace App\Twig;

use App\Helper\RelativeTimeHelper;
use App\Helper\UserDateHelper;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Dates dans la langue et le fuseau de l'utilisateur connecté, comme les isoFormat() de
 * Carbon des vues Laravel.
 */
final readonly class DateExtension
{
    public function __construct(
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string $pattern motif ICU (« d MMMM y HH:mm »)
     */
    #[AsTwigFunction('user_date')]
    public function userDate(?\DateTimeInterface $date, string $pattern): string
    {
        $user = $this->security->getUser();
        if (!$date instanceof \DateTimeInterface || !$user instanceof User) {
            return '';
        }

        return UserDateHelper::format($date, $user, $pattern);
    }

    #[AsTwigFilter('time_ago')]
    public function timeAgo(\DateTimeInterface $date): string
    {
        return RelativeTimeHelper::diffForHumans($date, $this->clock->now());
    }

    #[AsTwigFilter('capitalize_first')]
    public function capitalizeFirst(string $text): string
    {
        return mb_ucfirst($text);
    }
}
