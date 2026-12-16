<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\BackupDestinations\CheckSftpConnection;
use App\Models\BackupDestination;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Job to check the connection to an SFTP backup destination.
 */
class CheckBackupDestinationSftpConnectionJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * @param  BackupDestination  $backupDestination  The backup destination to check.
     */
    public function __construct(public BackupDestination $backupDestination)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(CheckSftpConnection $checkSftpConnection): void
    {
        $checkSftpConnection->handle($this->backupDestination);
    }
}
