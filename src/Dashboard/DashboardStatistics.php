<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Api\Resource\UserDates;
use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Données des graphiques du tableau de bord (méthodes statiques de BackupTask dans Laravel).
 * Écart voulu : le taux de réussite ne compte que les journaux de l'utilisateur (Laravel
 * comptait ceux de tous les utilisateurs).
 */
final readonly class DashboardStatistics
{
    private const array FILE_SIZE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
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
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT COUNT(*) AS count, DATE_TRUNC('month', d.created_at) AS month_date
            FROM backup_task_data d
            JOIN backup_tasks t ON t.id = d.backup_task_id
            WHERE t.user_id = :user AND d.created_at >= :start AND d.created_at <= :end
            GROUP BY month_date
            ORDER BY month_date
            SQL, [
            'user' => $user->getId(),
            'start' => $now->modify('first day of -6 months')->setTime(0, 0)->format('Y-m-d H:i:s'),
            'end' => $now->format('Y-m-d H:i:s'),
        ]);

        $months = [];
        foreach ($rows as $row) {
            $month = new \DateTimeImmutable((string) $row['month_date'], new \DateTimeZone($user->getTimezone()));
            $months[mb_ucfirst(UserDates::format($month, $user, 'MMM y'))] = (int) $row['count'];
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
        foreach ($this->connection->fetchAllAssociative('SELECT type, COUNT(*) AS count FROM backup_tasks WHERE user_id = :user GROUP BY type', ['user' => $user->getId()]) as $row) {
            $counts[$this->translator->trans(\is_string($row['type']) ? $row['type'] : 'Unknown')] = (int) $row['count'];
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
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT t.label, AVG(d.size) AS average_size
            FROM backup_task_data d
            JOIN backup_tasks t ON t.id = d.backup_task_id
            WHERE d.size > 0 AND d.backup_task_id IN (
                SELECT d2.backup_task_id
                FROM backup_task_data d2
                JOIN backup_tasks t2 ON t2.id = d2.backup_task_id
                WHERE d2.size > 0 AND t2.user_id = :user
                GROUP BY d2.backup_task_id
                ORDER BY MAX(d2.created_at) DESC
                LIMIT 100
            )
            GROUP BY t.id, t.label, t.type
            SQL, ['user' => $user->getId()]);

        $sizes = [];
        foreach ($rows as $row) {
            $sizes[(string) $row['label']] = (int) $row['average_size'];
        }

        return [
            'labels' => array_keys($sizes),
            'datasets' => [[
                'label' => $this->translator->trans('Average Backup Size'),
                'data' => array_values($sizes),
                'backgroundColor' => 'rgba(54, 162, 235, 0.2)',
                'borderColor' => 'rgb(54, 162, 235)',
                'pointBackgroundColor' => 'rgb(54, 162, 235)',
            ]],
            'formatted' => array_values(array_map(self::fileSize(...), $sizes)),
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
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT DATE_TRUNC('month', l.created_at)::date AS month, COUNT(*) AS total,
                SUM(CASE WHEN l.successful_at IS NOT NULL THEN 1 ELSE 0 END) AS successful
            FROM backup_task_logs l
            JOIN backup_tasks t ON t.id = l.backup_task_id
            WHERE t.user_id = :user AND l.created_at BETWEEN :start AND :end
            GROUP BY month
            ORDER BY month
            SQL, [
            'user' => $user->getId(),
            'start' => $now->modify('first day of -5 months')->setTime(0, 0)->format('Y-m-d H:i:s'),
            'end' => $now->modify('last day of this month')->setTime(23, 59, 59)->format('Y-m-d H:i:s'),
        ]);

        return [
            'labels' => array_map(static fn (array $row): string => substr((string) $row['month'], 0, 7), $rows),
            'data' => array_map(static fn (array $row): float => (int) $row['total'] > 0 ? round((int) $row['successful'] / (int) $row['total'] * 100, 2) : 0.0, $rows),
        ];
    }

    /**
     * Number::fileSize() de Laravel : unités de 1024, sans décimale.
     */
    public static function fileSize(int $bytes): string
    {
        $unit = 0;
        $value = (float) $bytes;
        while (abs($value) / 1024 > 0.9 && $unit < \count(self::FILE_SIZE_UNITS) - 1) {
            $value /= 1024;
            ++$unit;
        }

        return \sprintf('%s %s', number_format($value), self::FILE_SIZE_UNITS[$unit]);
    }
}
