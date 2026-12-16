<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Fake;

use App\BackupEngine\Ssh\SftpClient;

/**
 * Serveur SSH en mémoire. Les réponses aux commandes sont choisies par expression
 * régulière, la dernière enregistrée en premier ; une commande sans réponse prévue
 * renvoie une chaîne vide.
 */
final class FakeSftpClient implements SftpClient
{
    /** @var list<string> */
    public array $commands = [];

    /** @var array<string, string> */
    public array $files = [];

    /** @var array<string, int> */
    public array $mtimes = [];

    /** @var list<string> */
    public array $directories = [];

    /** @var list<int> */
    public array $timeouts = [];

    public bool $connected = true;

    public bool $timedOut = false;

    public bool $failPut = false;

    /** Taille des paquets demandés par putFromCallback(), comme phpseclib (environ 32 Ko) */
    public int $packetSize = 32768;

    /** Les lectures échouent à partir de ce décalage (serveur qui ne répond plus) */
    public ?int $failReadsFrom = null;

    /** @var list<array{string, int, int}> lectures : fichier, décalage, longueur */
    public array $reads = [];

    public bool $failMkdir = false;

    public bool $failDelete = false;

    public string $lastError = '';

    /** @var array<string, string|false|\Closure(string): (string|false)> */
    private array $responses = [];

    /**
     * @param string|false|\Closure(string): (string|false) $response
     */
    public function on(string $pattern, string|false|\Closure $response): self
    {
        $this->responses[$pattern] = $response;

        return $this;
    }

    public function exec(string $command): string|false
    {
        $this->commands[] = $command;
        foreach (array_reverse($this->responses, true) as $pattern => $response) {
            if (1 === preg_match($pattern, $command)) {
                return $response instanceof \Closure ? $response($command) : $response;
            }
        }

        return '';
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    public function setTimeout(int $timeout): void
    {
        $this->timeouts[] = $timeout;
    }

    public function isTimeout(): bool
    {
        return $this->timedOut;
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function put(string $remoteFile, string $data): bool
    {
        if ($this->failPut) {
            return false;
        }
        $this->files[$remoteFile] = $data;

        return true;
    }

    public function putFromCallback(string $remoteFile, \Closure $source): bool
    {
        if ($this->failPut) {
            return false;
        }
        $this->files[$remoteFile] = '';
        while (null !== $packet = $source($this->packetSize)) {
            $this->files[$remoteFile] .= $packet;
        }

        return true;
    }

    public function get(string $remoteFile, string|false $localFile = false, int $offset = 0, int $length = -1): string|bool
    {
        $this->reads[] = [$remoteFile, $offset, $length];
        if (!isset($this->files[$remoteFile]) || (null !== $this->failReadsFrom && $offset >= $this->failReadsFrom)) {
            return false;
        }
        $content = substr($this->files[$remoteFile], $offset, -1 === $length ? null : $length);
        if (false === $localFile) {
            return $content;
        }

        return false !== file_put_contents($localFile, $content);
    }

    public function delete(string $path, bool $recursive = true): bool
    {
        if ($this->failDelete || !isset($this->files[$path])) {
            return false;
        }
        unset($this->files[$path]);

        return true;
    }

    public function mkdir(string $dir, int $mode = -1, bool $recursive = false): bool
    {
        if ($this->failMkdir || \in_array($dir, $this->directories, true)) {
            return false;
        }
        $this->directories[] = $dir;

        return true;
    }

    public function stat(string $filename): array|false
    {
        if (isset($this->files[$filename])) {
            return ['size' => \strlen($this->files[$filename]), 'type' => 1, 'mtime' => $this->mtimes[$filename] ?? 0];
        }
        if (\in_array($filename, $this->directories, true)) {
            return ['size' => 4096, 'type' => 2];
        }

        return false;
    }

    public function rawlist(string $dir): array|false
    {
        if (!\in_array($dir, $this->directories, true)) {
            return false;
        }
        $entries = ['.' => ['type' => 2], '..' => ['type' => 2]];
        foreach ($this->files as $path => $content) {
            if (\dirname($path) === $dir) {
                $entries[basename($path)] = ['type' => 1, 'size' => \strlen($content), 'mtime' => $this->mtimes[$path] ?? 0];
            }
        }

        return $entries;
    }
}
