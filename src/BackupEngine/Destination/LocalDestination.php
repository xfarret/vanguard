<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use App\BackupEngine\Ssh\SftpClient;
use Psr\Log\LoggerInterface;

/**
 * Destination « locale » : un dossier du serveur sauvegardé lui-même (store_path), écrit
 * par la connexion SSH de la sauvegarde.
 */
final readonly class LocalDestination implements Destination
{
    use TransferHelpers;

    public function __construct(
        private SftpClient $sftp,
        private string $storagePath,
        LoggerInterface $logger,
        int $retryDelaySeconds = 5,
        private int $attempts = 3,
    ) {
        $this->logger = $logger;
        $this->retryDelaySeconds = $retryDelaySeconds;
    }

    public function listFiles(string $pattern): array
    {
        $result = $this->sftp->exec(\sprintf('find %s -type f', escapeshellarg($this->storagePath)));
        if (false === $result) {
            return [];
        }
        $files = [];
        foreach (array_filter(explode("\n", $result)) as $file) {
            $relative = str_replace($this->storagePath.'/', '', $file);
            if (!self::matchesPattern($relative, $pattern)) {
                continue;
            }
            $stat = $this->sftp->stat($this->fullPath($relative));
            $files[$relative] = \is_array($stat) && isset($stat['mtime']) && is_numeric($stat['mtime']) ? (int) $stat['mtime'] : 0;
        }
        arsort($files);

        return array_map(strval(...), array_keys($files));
    }

    public function deleteFile(string $filePath): void
    {
        $fullPath = $this->fullPath($filePath);
        if (!$this->sftp->delete($fullPath)) {
            $this->logger->warning('Failed to delete file from remote local storage.', ['file_path' => $fullPath]);
        }
    }

    public function upload(SftpClient $source, string $remotePath, string $fileName, ?string $storagePath): bool
    {
        $fullPath = $this->fullPath($fileName, $storagePath);
        $this->logger->info('Starting to stream file to remote local storage.', ['remote_zip_path' => $remotePath, 'file_name' => $fileName, 'full_path' => $fullPath]);

        return $this->retry(function () use ($remotePath, $fullPath): bool {
            $directory = \dirname($fullPath);
            if (!$this->sftp->mkdir($directory, 0755, true) && \in_array($this->sftp->exec('ls -la '.escapeshellarg($directory)), [false, '', '0'], true)) {
                $this->logger->error('Failed to create or access directory', ['path' => $directory, 'sftp_error' => $this->sftp->getLastError()]);

                return false;
            }
            // Copie sur le même serveur : pas de transfert par la machine de Vanguard.
            $result = $this->sftp->exec(\sprintf('cp %s %s && echo OK', escapeshellarg($remotePath), escapeshellarg($fullPath)));
            if (!\is_string($result) || 'OK' !== trim($result)) {
                $this->logger->error('Failed to stream file to remote local storage', ['full_path' => $fullPath, 'sftp_error' => $this->sftp->getLastError()]);

                return false;
            }

            return true;
        }, $this->attempts);
    }

    public function fullPath(string $fileName, ?string $storagePath = null): string
    {
        $basePath = self::normalize($this->storagePath);
        if (null !== $storagePath && '' !== $storagePath) {
            $storagePath = self::normalize($storagePath);
            if (str_starts_with($storagePath, $basePath)) {
                $storagePath = substr($storagePath, \strlen($basePath));
            }
            $relativePath = trim($storagePath, '/').'/'.$fileName;
        } else {
            $relativePath = $fileName;
        }

        return self::normalize($basePath.'/'.$relativePath);
    }

    private static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        return rtrim((string) preg_replace('#/+#', '/', $path), '/');
    }
}
