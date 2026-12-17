<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Helper\FileSizeHelper;
use App\Manager\ApiUsageManager;
use App\Manager\BackupDestinationManager;
use App\Manager\BackupTaskDataManager;
use App\Manager\BackupTaskManager;
use App\Manager\RemoteServerManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Données de la page Statistiques (StatisticsPage et méthodes statiques de BackupTask et
 * ApiUsage dans Laravel). Écart voulu : tous les chiffres ne comptent que les données de
 * l'utilisateur (Laravel comptait celles de tous les utilisateurs, sauf les ressources et
 * l'API). Les jours sont en UTC, comme dans Laravel.
 */
readonly class StatisticsService
{
    private const int BACKUP_DAYS = 90;
    private const int API_DAYS = 30;

    public function __construct(
        private BackupTaskManager $backupTaskManager,
        private BackupTaskDataManager $backupTaskDataManager,
        private RemoteServerManager $remoteServerManager,
        private BackupDestinationManager $backupDestinationManager,
        private ApiUsageManager $apiUsageManager,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Volume sauvegardé sur 7 jours, sur un mois et depuis toujours, lisible.
     *
     * @return array{week: string, month: string, total: string}
     */
    public function backedUpVolumes(User $user): array
    {
        $now = $this->clock->now();

        return [
            'week' => FileSizeHelper::format($this->backupTaskDataManager->sumSizeForUser($user, $now->modify('-7 days'))),
            'month' => FileSizeHelper::format($this->backupTaskDataManager->sumSizeForUser($user, $now->modify('-1 month'))),
            'total' => FileSizeHelper::format($this->backupTaskDataManager->sumSizeForUser($user)),
        ];
    }

    /**
     * @return array{remote_servers: int, backup_destinations: int, active_tasks: int, paused_tasks: int}
     */
    public function resources(User $user): array
    {
        $paused = $this->backupTaskManager->countPausedForUser($user);

        return [
            'remote_servers' => $this->remoteServerManager->countForUser($user),
            'backup_destinations' => $this->backupDestinationManager->countForUser($user),
            'active_tasks' => $this->backupTaskManager->countForUser($user) - $paused,
            'paused_tasks' => $paused,
        ];
    }

    /**
     * Sauvegardes de fichiers et de bases de chaque jour des 90 derniers jours
     * (getBackupTasksData). Écart voulu : Laravel comptait les tâches créées, et toutes
     * dans la colonne « base » (il comparait le type à « Files »).
     *
     * @return array{labels: list<string>, files: list<int>, database: list<int>}
     */
    public function backupsPerDay(User $user): array
    {
        $end = $this->clock->now();
        $start = $end->modify(\sprintf('-%d days', self::BACKUP_DAYS - 1))->setTime(0, 0);
        $files = $database = self::days($start, $end);
        foreach ($this->backupTaskDataManager->countPerDayAndTypeForUser($user, $start, $end) as $row) {
            if (BackupTask::TYPE_FILES === $row['type']) {
                $files[$row['date']] = $row['count'];
            } else {
                $database[$row['date']] = $row['count'];
            }
        }

        return ['labels' => array_keys($files), 'files' => array_values($files), 'database' => array_values($database)];
    }

    /**
     * Taille moyenne des sauvegardes de chaque type de tâche, en Mo (getAverageBackupSizeData).
     * Écart voulu : Laravel donnait au graphique des tailles déjà mises en forme, qu'il ne
     * pouvait pas dessiner.
     *
     * @return array{labels: list<string>, data: list<float>}
     */
    public function averageSizeByType(User $user): array
    {
        $sizes = $this->backupTaskDataManager->averageSizeByTypeForUser($user);

        return [
            'labels' => array_map(fn (string $type): string => mb_ucfirst($this->translator->trans($type)), array_map(strval(...), array_keys($sizes))),
            'data' => array_values(array_map(static fn (int $bytes): float => round($bytes / 1024 / 1024, 2), $sizes)),
        ];
    }

    /**
     * Durée moyenne des sauvegardes de chaque jour des trois derniers mois, en minutes
     * (getCompletionTimeData). Seuls les jours avec une sauvegarde figurent.
     *
     * @return array{labels: list<string>, data: list<float>}
     */
    public function completionTime(User $user): array
    {
        $end = $this->clock->now();
        $rows = $this->backupTaskDataManager->averageDurationPerDayForUser($user, $end->modify('-3 months'), $end);

        return [
            'labels' => array_column($rows, 'date'),
            'data' => array_map(static fn (array $row): float => round($row['seconds'] / 60, 2), $rows),
        ];
    }

    /**
     * Appels à l'API de chaque jour des 30 derniers jours, au total et par méthode HTTP
     * (ApiUsage::getChartData() et getMethodBreakdownChartData()).
     *
     * @return array{labels: list<string>, total: list<int>, methods: list<array{label: string, data: list<int>}>}
     */
    public function apiUsage(User $user): array
    {
        $end = $this->clock->now()->setTime(23, 59, 59);
        $start = $end->modify(\sprintf('-%d days', self::API_DAYS - 1))->setTime(0, 0);
        $total = self::days($start, $end);
        $methods = [];
        foreach ($this->apiUsageManager->countPerDayAndMethodForUser($user, $start, $end) as $row) {
            $methods[$row['method']] ??= self::days($start, $end);
            $methods[$row['method']][$row['date']] = $row['count'];
            $total[$row['date']] += $row['count'];
        }
        ksort($methods);

        return [
            'labels' => array_keys($total),
            'total' => array_values($total),
            'methods' => array_map(static fn (string $method, array $counts): array => ['label' => $method, 'data' => array_values($counts)], array_map(strval(...), array_keys($methods)), array_values($methods)),
        ];
    }

    /**
     * @return array<string, int> chaque jour entre deux dates (AAAA-MM-JJ) => 0
     */
    private static function days(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $days = [];
        for ($day = $start->setTime(0, 0); $day <= $end; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = 0;
        }

        return $days;
    }
}
