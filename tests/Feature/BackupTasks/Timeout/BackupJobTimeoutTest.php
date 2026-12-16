<?php

declare(strict_types=1);

use App\Console\Commands\ResetInoperativeBackupTasksCommand;
use App\Jobs\RunDatabaseBackupTaskJob;
use App\Jobs\RunFileBackupTaskJob;
use App\Models\BackupTask;
use Illuminate\Support\Facades\Config;

test('backup jobs take their timeout from the configuration', function (string $jobClass): void {
    Config::set('backup.job_timeout', 7200);

    expect((new $jobClass(1))->timeout)->toBe(7200);
})->with([
    'database' => RunDatabaseBackupTaskJob::class,
    'files' => RunFileBackupTaskJob::class,
]);

test('a task running within the job timeout is not reset', function (): void {
    Config::set('backup.job_timeout', 7200);
    Config::set('backup.timeout_margin', 300);

    $running = BackupTask::factory()->create([
        'status' => BackupTask::STATUS_RUNNING,
        'last_script_update_at' => now()->subMinutes(100),
    ]);
    $stuck = BackupTask::factory()->create([
        'status' => BackupTask::STATUS_RUNNING,
        'last_script_update_at' => now()->subMinutes(126),
    ]);

    $this->artisan(ResetInoperativeBackupTasksCommand::class)->assertExitCode(0);

    expect($running->fresh()->status)->toBe(BackupTask::STATUS_RUNNING)
        ->and($stuck->fresh()->status)->toBe(BackupTask::STATUS_READY);
});

test('the default configuration keeps 30 minutes and a longer redis retry_after', function (): void {
    expect(config('backup.job_timeout'))->toBe(1800)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan(config('backup.job_timeout'))
        ->and(config('horizon.defaults.supervisor-1.timeout'))->toBeLessThan(config('queue.connections.redis.retry_after'));
});
