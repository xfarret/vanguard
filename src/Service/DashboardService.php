<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Helper\FileSizeHelper;
use App\Helper\UserDateHelper;
use App\Manager\BackupTaskDataManager;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Données des graphiques du tableau de bord (méthodes statiques de BackupTask dans Laravel).
 * Écart voulu : le taux de réussite ne compte que les journaux de l'utilisateur (Laravel
 * comptait ceux de tous les utilisateurs).
 */
readonly class DashboardService
{
    public function __construct(
        private BackupTaskManager $backupTaskManager,
        private BackupTaskLogManager $backupTaskLogManager,
        private BackupTaskDataManager $backupTaskDataManager,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Sauvegardes lancées aujourd'hui, jour de l'utilisateur.
     */
    public function backupsToday(User $user): int
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone($user->getTimezone()))->setTime(0, 0);
        $utc = new \DateTimeZone('UTC');

        return $this->backupTaskLogManager->countForUserBetween($user, $today->setTimezone($utc), $today->modify('+1 day -1 second')->setTimezone($utc))['total'];
    }

    /**
     * Sauvegardes de chaque mois depuis six mois (logsCountPerMonthForLastSixMonths) :
     * libellé « Mois AAAA » dans la langue de l'utilisateur => nombre.
     *
     * @return array<string, int>
     */
    public function backupsPerMonth(User $user): array
    {
        $now = $this->clock->now();
        $months = [];
        foreach ($this->backupTaskDataManager->countPerMonthForUser($user, $now->modify('first day of -6 months')->setTime(0, 0), $now) as $row) {
            $month = new \DateTimeImmutable($row['month'], new \DateTimeZone($user->getTimezone()));
            $months[mb_ucfirst(UserDateHelper::format($month, $user, 'MMM y'))] = $row['count'];
        }

        return $months;
    }

    /**
     * Nombre de tâches de chaque type (backupTasksCountByType), libellé traduit.
     *
     * @return array<string, int>
     */
    public function tasksByType(User $user): array
    {
        $counts = [];
        foreach ($this->backupTaskManager->countByTypeForUser($user) as $type => $count) {
            $counts[$this->translator->trans($type)] = $count;
        }

        return $counts;
    }

    /**
     * Taille moyenne des sauvegardes des 100 tâches sauvegardées le plus récemment
     * (backupSizeByTypeData), au format du graphique radar.
     *
     * @return array{labels: list<string>, datasets: list<array<string, mixed>>, formatted: list<string>}
     */
    public function averageSizes(User $user): array
    {
        $sizes = $this->backupTaskDataManager->averageSizesForUser($user);

        return [
            'labels' => array_map(strval(...), array_keys($sizes)),
            'datasets' => [[
                'label' => $this->translator->trans('Average Backup Size'),
                'data' => array_values($sizes),
                'backgroundColor' => 'rgba(54, 162, 235, 0.2)',
                'borderColor' => 'rgb(54, 162, 235)',
                'pointBackgroundColor' => 'rgb(54, 162, 235)',
            ]],
            'formatted' => array_values(array_map(FileSizeHelper::format(...), $sizes)),
        ];
    }

    /**
     * Pourcentage de sauvegardes réussies de chaque mois depuis six mois (getBackupSuccessRateData).
     *
     * @return array{labels: list<string>, data: list<float>}
     */
    public function successRate(User $user): array
    {
        $now = $this->clock->now();
        $rows = $this->backupTaskLogManager->countPerMonthForUser($user, $now->modify('first day of -5 months')->setTime(0, 0), $now->modify('last day of this month')->setTime(23, 59, 59));

        return [
            'labels' => array_column($rows, 'month'),
            'data' => array_map(static fn (array $row): float => $row['total'] > 0 ? round($row['successful'] / $row['total'] * 100, 2) : 0.0, $rows),
        ];
    }
}
