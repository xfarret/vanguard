<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Backup\Tasks\FileBackupTask;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Job to run a file backup task.
 *
 * This job is queued and executes a FileBackupTask for a specific backup task ID.
 * Its timeout comes from config('backup.job_timeout') (BACKUP_JOB_TIMEOUT, 30 minutes by default).
 */
class RunFileBackupTaskJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 1800; // Replaced by config('backup.job_timeout') in the constructor.

    /**
     * Create a new job instance.
     *
     * @param  int  $backupTaskId  The ID of the file backup task to run.
     */
    public function __construct(public int $backupTaskId)
    {
        $this->timeout = (int) config('backup.job_timeout');
    }

    /**
     * Execute the job.
     *
     * This method creates a new instance of FileBackupTask with the provided
     * backup task ID and calls its handle method to perform the file backup.
     *
     * @throws Exception
     */
    public function handle(): void
    {
        $fileBackupTask = new FileBackupTask($this->backupTaskId);
        $fileBackupTask->handle();
    }
}
