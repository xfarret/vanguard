<?php

declare(strict_types=1);

namespace App\Services\Backup\Destinations;

use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\Contracts\BackupDestinationInterface;
use App\Services\Backup\Traits\BackupHelpers;
use Exception;
use Illuminate\Support\Facades\Log;
use Override;
use phpseclib3\Net\SFTP as PhpseclibSftp;
use RuntimeException;

/**
 * SFTP Backup Destination
 *
 * Stores backups in a directory of another server, reached over SSH/SFTP.
 * The file is read from the source server, goes through Vanguard, and is
 * written to the destination: the two servers never talk to each other.
 *
 * Every path on the destination sits under its base directory; the store
 * path of a backup task is a sub-directory of it.
 */
class Sftp implements BackupDestinationInterface
{
    use BackupHelpers;

    /**
     * The SFTP file type of a directory (NET_SFTP_TYPE_DIRECTORY in phpseclib).
     */
    private const int TYPE_DIRECTORY = 2;

    /**
     * The SFTP file type of a regular file (NET_SFTP_TYPE_REGULAR in phpseclib).
     */
    private const int TYPE_REGULAR = 1;

    /**
     * @param  SFTPInterface  $sftp  The connection to the destination server
     * @param  string  $basePath  The base directory of the destination
     * @param  string|null  $storagePath  The store path of the backup task, used to list files for rotation
     */
    public function __construct(
        protected SFTPInterface $sftp,
        protected string $basePath,
        protected ?string $storagePath = null
    ) {}

    /**
     * List the backup files matching a pattern, newest first.
     *
     * Only the directory the backup task stores its files in is listed.
     *
     * @param  string  $pattern  A shell wildcard pattern, such as backup_12_*.zip
     * @return array<string> The full paths of the matching files
     */
    #[Override]
    public function listFiles(string $pattern): array
    {
        $directory = dirname($this->getFullPath('placeholder', $this->storagePath));
        $entries = $this->sftp->rawlist($directory);

        if ($entries === false) {
            Log::error('[SFTP destination] Failed to list directory.', ['directory' => $directory, 'error' => $this->sftp->getLastError()]);

            return [];
        }

        $files = [];

        foreach ($entries as $name => $attributes) {
            $name = (string) $name;

            if (($attributes['type'] ?? null) !== self::TYPE_REGULAR || ! fnmatch($pattern, $name)) {
                continue;
            }

            $files[$directory . '/' . $name] = (int) ($attributes['mtime'] ?? 0);
        }

        arsort($files);

        return array_keys($files);
    }

    /**
     * Delete a file from the destination.
     *
     * @param  string  $filePath  A full path, or a path relative to the base directory
     *
     * @throws RuntimeException If the file cannot be deleted
     */
    #[Override]
    public function deleteFile(string $filePath): void
    {
        $fullPath = str_starts_with($filePath, '/') ? $this->normalizePath($filePath) : $this->getFullPath($filePath);

        if (! $this->sftp->delete($fullPath, false)) {
            throw new RuntimeException(sprintf('Failed to delete %s from the SFTP destination: %s', $fullPath, $this->sftp->getLastError()));
        }

        Log::info('[SFTP destination] File deleted.', ['file_path' => $fullPath]);
    }

    /**
     * Copy a file from the source server to the destination.
     *
     * @param  SFTPInterface  $sftp  The connection to the source server
     * @param  string  $remoteZipPath  The path of the file on the source server
     * @param  string  $fileName  The name to give the file on the destination
     * @param  string|null  $storagePath  The sub-directory of the base directory to store it in
     * @param  int  $retries  The number of attempts
     * @param  int  $delay  The delay between attempts, in seconds
     * @return bool True if the file was copied
     */
    #[Override]
    public function streamFiles(
        SFTPInterface $sftp,
        string $remoteZipPath,
        string $fileName,
        ?string $storagePath = null,
        int $retries = 3,
        int $delay = 5
    ): bool {
        $fullPath = $this->getFullPath($fileName, $storagePath);

        Log::info('[SFTP destination] Starting to stream file.', [
            'remote_path' => $remoteZipPath,
            'full_path' => $fullPath,
        ]);

        return (bool) $this->retryCommand(
            fn (): bool => $this->performFileStreaming($sftp, $remoteZipPath, $fullPath),
            $retries,
            $delay
        );
    }

    /**
     * Get the full path of a file on the destination.
     *
     * The store path is taken relative to the base directory; a store path that
     * already starts with the base directory is not repeated.
     */
    public function getFullPath(string $fileName, ?string $storagePath = null): string
    {
        $basePath = $this->normalizePath($this->basePath);

        if ($storagePath !== null && trim($storagePath, '/') !== '') {
            $storagePath = $this->normalizePath($storagePath);

            if ($storagePath === $basePath || str_starts_with($storagePath, rtrim($basePath, '/') . '/')) {
                $storagePath = substr($storagePath, strlen($basePath));
            }

            return $this->normalizePath($basePath . '/' . trim($storagePath, '/') . '/' . $fileName);
        }

        return $this->normalizePath($basePath . '/' . $fileName);
    }

    /**
     * Make sure a directory exists on the destination, creating it if needed.
     */
    public function ensureDirectoryExists(string $path): bool
    {
        if ($this->isDirectory($path)) {
            return true;
        }

        if ($this->sftp->mkdir($path, 0755, true)) {
            Log::info('[SFTP destination] Directory created.', ['path' => $path]);

            return true;
        }

        Log::error('[SFTP destination] Failed to create directory.', ['path' => $path, 'error' => $this->sftp->getLastError()]);

        return false;
    }

    /**
     * Check that a path is a directory on the destination.
     */
    public function isDirectory(string $path): bool
    {
        $stat = $this->sftp->stat($path);

        return is_array($stat) && ($stat['type'] ?? null) === self::TYPE_DIRECTORY;
    }

    /**
     * Download the file from the source server, then upload it to the destination.
     *
     * The file goes through a temporary file on the Vanguard server, uploaded
     * from disk so it is never loaded whole in memory.
     */
    protected function performFileStreaming(SFTPInterface $sourceSftp, string $remotePath, string $fullPath): bool
    {
        $tempFile = null;

        try {
            $tempFile = $this->downloadFileViaSFTP($sourceSftp, $remotePath);

            if (! $this->ensureDirectoryExists(dirname($fullPath))) {
                return false;
            }

            if (! $this->sftp->put($fullPath, $tempFile, PhpseclibSftp::SOURCE_LOCAL_FILE)) {
                Log::error('[SFTP destination] Failed to upload file.', ['full_path' => $fullPath, 'error' => $this->sftp->getLastError()]);

                return false;
            }

            Log::info('[SFTP destination] File successfully streamed.', ['full_path' => $fullPath]);

            return true;
        } catch (Exception $exception) {
            Log::error('[SFTP destination] Failed to stream file.', ['full_path' => $fullPath, 'error' => $exception->getMessage()]);

            return false;
        } finally {
            if ($tempFile !== null) {
                $this->cleanUpTempFile($tempFile);
            }
        }
    }

    /**
     * Collapse duplicate slashes and drop a trailing slash.
     */
    protected function normalizePath(string $path): string
    {
        $path = (string) preg_replace('#/+#', '/', $path);

        return $path === '/' ? $path : rtrim($path, '/');
    }
}
