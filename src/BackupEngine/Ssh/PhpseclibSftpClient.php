<?php

declare(strict_types=1);

namespace App\BackupEngine\Ssh;

use phpseclib3\Net\SFTP;

final readonly class PhpseclibSftpClient implements SftpClient
{
    public function __construct(private SFTP $sftp)
    {
    }

    public function exec(string $command): string|false
    {
        $result = $this->sftp->exec($command);

        return \is_string($result) ? $result : false;
    }

    public function getLastError(): string
    {
        return $this->sftp->getLastError();
    }

    public function setTimeout(int $timeout): void
    {
        $this->sftp->setTimeout($timeout);
    }

    public function isTimeout(): bool
    {
        return $this->sftp->isTimeout();
    }

    public function isConnected(): bool
    {
        return $this->sftp->isConnected();
    }

    public function put(string $remoteFile, string $data): bool
    {
        return $this->sftp->put($remoteFile, $data);
    }

    public function putFromCallback(string $remoteFile, \Closure $source): bool
    {
        return $this->sftp->put($remoteFile, $source, SFTP::SOURCE_CALLBACK);
    }

    public function get(string $remoteFile, string|false $localFile = false, int $offset = 0, int $length = -1): string|bool
    {
        return $this->sftp->get($remoteFile, $localFile, $offset, $length);
    }

    public function delete(string $path, bool $recursive = true): bool
    {
        return $this->sftp->delete($path, $recursive);
    }

    public function mkdir(string $dir, int $mode = -1, bool $recursive = false): bool
    {
        return $this->sftp->mkdir($dir, $mode, $recursive);
    }

    public function stat(string $filename): array|false
    {
        return $this->sftp->stat($filename);
    }

    public function rawlist(string $dir): array|false
    {
        /** @var array<string, array<string, mixed>>|false */
        return $this->sftp->rawlist($dir);
    }
}
