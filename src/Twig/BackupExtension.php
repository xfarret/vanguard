<?php

declare(strict_types=1);

namespace App\Twig;

use App\Api\Resource\UserDates;
use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/**
 * Textes des tâches et des destinations dans la langue et le fuseau de l'utilisateur
 * (runTimeFormatted(), lastRunFormatted() et BackupDestination::type() de Laravel).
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

        return $user instanceof User ? UserDates::localTime($task->getTimeToRunAt(), $user) : $task->getTimeToRunAt();
    }

    #[AsTwigFunction('task_last_run')]
    public function lastRun(BackupTask $task): ?string
    {
        $lastRun = $task->getLastRunAt();
        $user = $this->security->getUser();
        if (null === $lastRun || !$user instanceof User) {
            return null;
        }

        return UserDates::format($lastRun, $user, 'd MMMM y HH:mm');
    }

    /**
     * Les libellés traduisibles passent ensuite par le filtre trans.
     */
    #[AsTwigFunction('destination_type')]
    public function destinationType(BackupDestination $destination): ?string
    {
        return match ($destination->getType()) {
            BackupDestination::TYPE_S3 => 'S3',
            BackupDestination::TYPE_CUSTOM_S3 => 'Custom S3',
            BackupDestination::TYPE_LOCAL => 'Local',
            BackupDestination::TYPE_DO_SPACES => 'DigitalOcean Spaces',
            BackupDestination::TYPE_SFTP => 'SFTP',
            default => null,
        };
    }
}
