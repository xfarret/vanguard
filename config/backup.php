<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Backup Job Timeout
    |--------------------------------------------------------------------------
    |
    | The longest a backup job may run, in seconds: dump or archive, optional
    | encryption and upload to the destination. A large database or a slow
    | link to the destination may need more than the default 30 minutes.
    |
    | The Redis queue "retry_after" and the reset of stuck backup tasks are
    | derived from this value, so that a running backup is never handed to
    | another worker nor marked as stuck.
    |
    */

    'job_timeout' => max(60, (int) env('BACKUP_JOB_TIMEOUT', 1800)),

    /*
    | Seconds added to the job timeout before the queue hands a job to another
    | worker, and before a task still marked as running is reset to ready.
    */

    'timeout_margin' => 300,

];
