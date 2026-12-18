<?php

declare(strict_types=1);

namespace App\Twig;

use App\Helper\UserDateHelper;
use App\Entity\BackupTask;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Textes des tâches dans la langue et le fuseau de l'utilisateur
 * (runTimeFormatted() et lastRunFormatted() de Laravel).
 */
final readonly class BackupExtension
{
    public function __construct(
        private Security $security,
    ) {
    }

    #[AsTwigFunction('task_run_time')]
    public function runTime(BackupTask $task): ?string
    {
        $user = $this->security->getUser();

        return $user instanceof User ? UserDateHelper::localTime($task->getTimeToRunAt(), $user) : $task->getTimeToRunAt();
    }

    #[AsTwigFunction('task_last_run')]
    public function lastRun(BackupTask $task): ?string
    {
        $lastRun = $task->getLastRunAt();
        $user = $this->security->getUser();
        if (!$lastRun instanceof \DateTimeImmutable || !$user instanceof User) {
            return null;
        }

        return UserDateHelper::format($lastRun, $user, 'd MMMM y HH:mm');
    }

    /**
     * Date dans la langue et le fuseau de l'utilisateur (isoFormat() de Carbon), motif ICU.
     */
    #[AsTwigFilter('user_date')]
    public function userDate(\DateTimeInterface $date, string $pattern): string
    {
        $user = $this->security->getUser();

        return $user instanceof User ? UserDateHelper::format($date, $user, $pattern) : $date->format(\DATE_ATOM);
    }
}
