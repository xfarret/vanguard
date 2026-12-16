<?php

declare(strict_types=1);

namespace App\Actions\BackupDestinations;

use App\Events\BackupDestinationConnectionCheck;
use App\Models\BackupDestination;
use App\Services\Backup\Destinations\Sftp;
use App\Services\Backup\Destinations\SftpConnector;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks the connection to an SFTP backup destination.
 *
 * The destination is reachable when Vanguard can log in with its SSH key,
 * the base directory exists (it is created if missing), and a file can be
 * written to it and deleted.
 */
class CheckSftpConnection
{
    public function __construct(private readonly SftpConnector $sftpConnector) {}

    /**
     * Check the SFTP destination and record its status.
     *
     * @return bool True if the destination is reachable and writable
     */
    public function handle(BackupDestination $backupDestination): bool
    {
        if (! $backupDestination->isSftpConnection()) {
            Log::info('[SFTP] Backup destination is not an SFTP connection. Skipping.');

            return false;
        }

        try {
            $sftp = $this->sftpConnector->connect($backupDestination, 30);
            $destination = new Sftp($sftp, (string) $backupDestination->getAttribute('sftp_path'));

            $basePath = $destination->getFullPath('');
            $probePath = $destination->getFullPath('.vanguard-connection-check-' . bin2hex(random_bytes(4)));

            $writable = $destination->ensureDirectoryExists($basePath)
                && $sftp->put($probePath, 'vanguard')
                && $sftp->delete($probePath, false);

            if (! $writable) {
                Log::error('[SFTP] Destination directory is not writable.', ['path' => $basePath, 'error' => $sftp->getLastError()]);
            }
        } catch (Throwable $throwable) {
            Log::error('[SFTP] Connection check failed: ' . $throwable->getMessage());
            $writable = false;
        }

        $status = $writable ? BackupDestination::STATUS_REACHABLE : BackupDestination::STATUS_UNREACHABLE;

        BackupDestinationConnectionCheck::dispatch($backupDestination, $status);

        if ($writable) {
            $backupDestination->markAsReachable();
        } else {
            $backupDestination->markAsUnreachable();
        }

        return $writable;
    }
}
