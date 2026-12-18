<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Backup;

use App\Service\Backup\BackupScheduleService;
use App\Entity\BackupTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règles de BackupTask::eligibleToRunNow() dans Laravel, et heure unique par serveur.
 */
final class BackupScheduleServiceTest extends TestCase
{
    private BackupScheduleService $backupScheduleService;

    protected function setUp(): void
    {
        $this->backupScheduleService = new BackupScheduleService();
    }

    /**
     * @return iterable<string, array{?string, ?string, ?int, ?string, ?string}>
     */
    public static function expressions(): iterable
    {
        yield 'quotidien' => [BackupTask::FREQUENCY_DAILY, '02:30', null, null, '30 2 * * *'];
        yield 'quotidien à minuit' => [BackupTask::FREQUENCY_DAILY, '00:00', null, null, '0 0 * * *'];
        yield 'hebdomadaire' => [BackupTask::FREQUENCY_WEEKLY, '23:05', 1, null, '5 23 * * 1'];
        yield 'hebdomadaire sans jour' => [BackupTask::FREQUENCY_WEEKLY, '23:05', null, null, null];
        yield 'cron personnalisé, prioritaire' => [BackupTask::FREQUENCY_DAILY, '02:30', null, '0 4 * * 0', '0 4 * * 0'];
        yield 'raccourci cron' => [null, null, null, '@daily', '0 0 * * *'];
        yield 'cron invalide' => [null, null, null, 'tous les jours', null];
        yield 'sans planning' => [null, null, null, null, null];
        yield 'heure invalide' => [BackupTask::FREQUENCY_DAILY, '2h30', null, null, null];
    }

    #[DataProvider('expressions')]
    public function testItTurnsEachModeIntoACronExpression(?string $frequency, ?string $time, ?int $day, ?string $custom, ?string $expected): void
    {
        self::assertSame($expected, BackupScheduleService::cronExpression($this->task($frequency, $time, $day, $custom)));
    }

    public function testItIsDueAtItsMinuteInUtc(): void
    {
        $task = $this->task(BackupTask::FREQUENCY_WEEKLY, '02:30', 3);

        self::assertTrue($this->backupScheduleService->isDueAt($task, new \DateTimeImmutable('2026-12-16 02:30:00 UTC')));
        self::assertTrue($this->backupScheduleService->isDueAt($task, new \DateTimeImmutable('2026-12-16 03:30:00+01:00')));
        self::assertFalse($this->backupScheduleService->isDueAt($task, new \DateTimeImmutable('2026-12-16 02:31:00 UTC')));
        self::assertFalse($this->backupScheduleService->isDueAt($task, new \DateTimeImmutable('2026-12-17 02:30:00 UTC')));
        self::assertFalse($this->backupScheduleService->isDueAt($this->task(), new \DateTimeImmutable('2026-12-16 02:30:00 UTC')));
    }

    public function testItGivesTheNextRun(): void
    {
        $next = $this->backupScheduleService->nextRunAfter($this->task(BackupTask::FREQUENCY_DAILY, '02:30'), new \DateTimeImmutable('2026-12-16 10:00:00 UTC'));

        self::assertEquals(new \DateTimeImmutable('2026-12-17 02:30:00 UTC'), $next);
        self::assertNull($this->backupScheduleService->nextRunAfter($this->task(), new \DateTimeImmutable()));
        self::assertEquals(new \DateTimeImmutable('2027-08-01 00:05:00 UTC'), $this->backupScheduleService->nextRunAfter($this->task(custom: '5 0 * 8 *'), new \DateTimeImmutable('2026-12-16 10:00:00 UTC')));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function conflicts(): iterable
    {
        yield 'même heure tous les jours' => ['30 2 * * *', '30 2 * * *', true];
        yield 'autre minute' => ['30 2 * * *', '31 2 * * *', false];
        yield 'quotidien et hebdomadaire à la même heure' => ['30 2 * * *', '30 2 * * 1', true];
        yield 'deux jours de semaine différents' => ['30 2 * * 1', '30 2 * * 2', false];
        yield 'toutes les 15 minutes contre 02:30' => ['*/15 * * * *', '30 2 * * *', true];
        yield 'toutes les 15 minutes contre 02:31' => ['*/15 * * * *', '31 2 * * *', false];
        yield 'plage horaire' => ['0 8-18 * * *', '0 12 * * *', true];
        yield 'hors plage horaire' => ['0 8-18 * * *', '0 20 * * *', false];
        yield 'liste et pas' => ['5,35 */6 * * *', '35 12 * * *', true];
        yield 'plage et pas' => ['5-59/20 * * * *', '45 3 * * *', true];
        yield 'premier du mois contre dimanche' => ['0 4 1 * *', '0 4 * * 0', true];
        yield '29 février 2028, dans la fenêtre' => ['0 4 29 2 *', '0 4 * * *', true];
        yield '30 février, jamais' => ['0 4 30 2 *', '0 4 * * *', false];
        yield 'le 1er ou le lundi, contre le mardi' => ['0 4 1 * 1', '0 4 * * 2', true];
        yield 'le 1er de janvier ou le lundi de janvier, contre juin' => ['0 4 1 1 1', '0 4 * 6 *', false];
        yield 'fin de mois' => ['0 4 L * *', '0 4 31 12 *', true];
    }

    #[DataProvider('conflicts')]
    public function testItFindsTwoRunsAtTheSameMinute(string $first, string $second, bool $expected): void
    {
        $from = new \DateTimeImmutable('2027-03-01 00:00:00 UTC');

        self::assertSame($expected, $this->backupScheduleService->conflicts($first, $second, $from));
        self::assertSame($expected, $this->backupScheduleService->conflicts($second, $first, $from));
    }

    private function task(?string $frequency = null, ?string $time = null, ?int $day = null, ?string $custom = null): BackupTask
    {
        return new BackupTask()
            ->setFrequency($frequency)
            ->setTimeToRunAt($time)
            ->setWeeklyDay($day)
            ->setCustomCronExpression($custom);
    }
}
