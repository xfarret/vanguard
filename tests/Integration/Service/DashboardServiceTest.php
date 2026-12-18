<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\BackupTask;
use App\Helper\FileSizeHelper;
use App\Service\DashboardService;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Données du tableau de bord (logsCountPerMonthForLastSixMonths(), backupTasksCountByType(),
 * getBackupSuccessRateData() et backupSizeByTypeData() de BackupTask dans Laravel).
 */
final class DashboardServiceTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testItCountsTheBackupsOfEachOfTheLastSixMonths(): void
    {
        self::mockTime('2024-07-30 12:00:00');
        $user = UserFactory::createOne(['language' => 'en', 'timezone' => 'UTC']);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        foreach (['2024-02-01', '2024-03-01', '2024-04-01', '2024-05-01', '2024-06-01'] as $day) {
            $this->insertData($task, 1000, $day.' 10:00:00');
        }
        $this->insertData(BackupTaskFactory::createOne(), 1000, '2024-06-01 10:00:00');

        self::assertSame(
            ['Feb 2024' => 1, 'Mar 2024' => 1, 'Apr 2024' => 1, 'May 2024' => 1, 'Jun 2024' => 1],
            $this->dashboardService()->backupsPerMonth($user),
        );
    }

    public function testItCountsTheTasksOfEachType(): void
    {
        $user = UserFactory::createOne();
        BackupTaskFactory::createOne(['user' => $user]);
        BackupTaskFactory::createOne(['user' => $user, 'type' => BackupTask::TYPE_DATABASE]);
        BackupTaskFactory::createOne();

        $counts = $this->dashboardService()->tasksByType($user);
        ksort($counts);

        self::assertSame(['database' => 1, 'files' => 1], $counts);
    }

    public function testTheSuccessRateOnlyListsTheMonthsWithBackups(): void
    {
        self::mockTime('2023-07-30 12:00:00');
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        foreach (['2023-03-01', '2023-04-01', '2023-05-01'] as $day) {
            for ($i = 0; $i < 10; ++$i) {
                $log = BackupTaskLogFactory::createOne(['backupTask' => $task, 'successfulAt' => $i < 8 ? new \DateTimeImmutable($day) : null]);
                self::getContainer()->get(Connection::class)->update('backup_task_logs', ['created_at' => $day.' 10:00:00'], ['id' => $log->getId()]);
            }
        }

        self::assertSame(
            ['labels' => ['2023-03', '2023-04', '2023-05'], 'data' => [80.0, 80.0, 80.0]],
            $this->dashboardService()->successRate($user),
        );
    }

    public function testItGivesTheAverageSizeOfEachTaskForTheChart(): void
    {
        $user = UserFactory::createOne();
        $this->insertData(BackupTaskFactory::createOne(['user' => $user, 'label' => 'Database Backup', 'type' => BackupTask::TYPE_DATABASE]), 143434, '2024-01-01 10:00:00');
        $this->insertData(BackupTaskFactory::createOne(['user' => $user, 'label' => 'File Backup']), 287868, '2024-01-02 10:00:00');

        $sizes = $this->dashboardService()->averageSizes($user);

        self::assertEqualsCanonicalizing(['Database Backup', 'File Backup'], $sizes['labels']);
        self::assertCount(1, $sizes['datasets']);
        self::assertSame('Average Backup Size', $sizes['datasets'][0]['label']);
        self::assertEqualsCanonicalizing([143434, 287868], $sizes['datasets'][0]['data']);
        self::assertEqualsCanonicalizing([FileSizeHelper::format(143434), FileSizeHelper::format(287868)], $sizes['formatted']);
    }

    private function dashboardService(): DashboardService
    {
        return self::getContainer()->get(DashboardService::class);
    }

    private function insertData(BackupTask $task, int $size, string $createdAt): void
    {
        self::getContainer()->get(Connection::class)->insert('backup_task_data', [
            'backup_task_id' => $task->getId(),
            'size' => $size,
            'duration' => '120',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
