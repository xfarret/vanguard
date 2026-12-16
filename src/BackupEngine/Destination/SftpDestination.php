<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use App\BackupEngine\Exception\DestinationException;
use App\BackupEngine\Ssh\SftpClient;
use Psr\Log\LoggerInterface;

/**
 * Destination SFTP : un autre serveur, joint avec la clé de Vanguard. Le fichier passe du
 * serveur sauvegardé à la destination par morceaux, sans fichier temporaire sur Vanguard
 * (Laravel le téléchargeait en entier avant de l'envoyer).
 */
final readonly class SftpDestination implements Destination
{
    use TransferHelpers;

    /**
     * Taille des lectures sur le serveur sauvegardé. phpseclib demande des paquets
     * d'environ 32 Ko : les servir depuis un tampon évite un aller-retour par paquet.
     */
    public const int CHUNK_SIZE = 4 * 1024 * 1024;

    private const int TYPE_REGULAR = 1;
    private const int TYPE_DIRECTORY = 2;

    public function __construct(
        private SftpClient $sftp,
        private string $basePath,
        private ?string $storagePath,
        LoggerInterface $logger,
        int $retryDelaySeconds = 5,
        private int $attempts = 3,
        private int $chunkSize = self::CHUNK_SIZE,
    ) {
        $this->logger = $logger;
        $this->retryDelaySeconds = $retryDelaySeconds;
    }

    public function listFiles(string $pattern): array
    {
        $directory = \dirname($this->fullPath('placeholder', $this->storagePath));
        $entries = $this->sftp->rawlist($directory);
        if (false === $entries) {
            $this->logger->error('[SFTP destination] Failed to list directory.', ['directory' => $directory, 'error' => $this->sftp->getLastError()]);

            return [];
        }
        $files = [];
        foreach ($entries as $name => $attributes) {
            $name = (string) $name;
            if (self::TYPE_REGULAR !== ($attributes['type'] ?? null) || !fnmatch($pattern, $name)) {
                continue;
            }
            $mtime = $attributes['mtime'] ?? 0;
            $files[$directory.'/'.$name] = is_numeric($mtime) ? (int) $mtime : 0;
        }
        arsort($files);

        return array_map(strval(...), array_keys($files));
    }

    public function deleteFile(string $filePath): void
    {
        $fullPath = str_starts_with($filePath, '/') ? self::normalize($filePath) : $this->fullPath($filePath);
        if (!$this->sftp->delete($fullPath, false)) {
            throw new DestinationException(\sprintf('Failed to delete %s from the SFTP destination: %s', $fullPath, $this->sftp->getLastError()));
        }
    }

    public function upload(SftpClient $source, string $remotePath, string $fileName, ?string $storagePath): bool
    {
        $fullPath = $this->fullPath($fileName, $storagePath);
        $this->logger->info('[SFTP destination] Starting to stream file.', ['remote_path' => $remotePath, 'full_path' => $fullPath]);

        return $this->retry(fn (): bool => $this->transfer($source, $remotePath, $fullPath), $this->attempts);
    }

    /**
     * Chemin dans le dossier de base de la destination. Un $storagePath déjà préfixé par ce
     * dossier n'est pas répété.
     */
    public function fullPath(string $fileName, ?string $storagePath = null): string
    {
        $basePath = self::normalize($this->basePath);
        if (null !== $storagePath && '' !== trim($storagePath, '/')) {
            $storagePath = self::normalize($storagePath);
            if ($storagePath === $basePath || str_starts_with($storagePath, rtrim($basePath, '/').'/')) {
                $storagePath = substr($storagePath, \strlen($basePath));
            }

            return self::normalize($basePath.'/'.trim($storagePath, '/').'/'.$fileName);
        }

        return self::normalize($basePath.'/'.$fileName);
    }

    private function transfer(SftpClient $source, string $remotePath, string $fullPath): bool
    {
        $stat = $source->stat($remotePath);
        $size = \is_array($stat) && isset($stat['size']) && is_numeric($stat['size']) ? (int) $stat['size'] : -1;
        if ($size < 0) {
            $this->logger->error('[SFTP destination] Unable to read the size of the remote file.', ['remote_path' => $remotePath, 'error' => $source->getLastError()]);

            return false;
        }

        $directory = \dirname($fullPath);
        $directoryStat = $this->sftp->stat($directory);
        $isDirectory = \is_array($directoryStat) && self::TYPE_DIRECTORY === ($directoryStat['type'] ?? null);
        if (!$isDirectory && !$this->sftp->mkdir($directory, 0755, true)) {
            $this->logger->error('[SFTP destination] Failed to create directory.', ['path' => $directory, 'error' => $this->sftp->getLastError()]);

            return false;
        }

        try {
            $uploaded = $this->sftp->putFromCallback($fullPath, $this->chunks($source, $remotePath, $size));
        } catch (DestinationException $exception) {
            $this->logger->error('[SFTP destination] Failed to stream file.', ['full_path' => $fullPath, 'error' => $exception->getMessage()]);
            $this->sftp->delete($fullPath, false);

            return false;
        }
        if (!$uploaded) {
            $this->logger->error('[SFTP destination] Failed to upload file.', ['full_path' => $fullPath, 'error' => $this->sftp->getLastError()]);

            return false;
        }

        return true;
    }

    /**
     * Source des paquets pour putFromCallback() : lit le serveur sauvegardé par morceaux
     * de $chunkSize octets et ne garde qu'un morceau en mémoire.
     *
     * @return \Closure(int): ?string
     */
    private function chunks(SftpClient $source, string $remotePath, int $size): \Closure
    {
        $offset = 0;
        $buffer = '';
        $position = 0;

        // Le tampon est lu par position : le raccourcir à chaque paquet recopierait les
        // 4 Mo restants, et divisait le débit par trois (mesuré sur 100 Mo).
        return function (int $length) use ($source, $remotePath, $size, &$offset, &$buffer, &$position): ?string {
            if ($position >= \strlen($buffer)) {
                if ($offset >= $size) {
                    return null;
                }
                $expected = min($this->chunkSize, $size - $offset);
                $chunk = $source->get($remotePath, false, $offset, $expected);
                if (!\is_string($chunk) || \strlen($chunk) !== $expected) {
                    throw new DestinationException(\sprintf('Read %s bytes of the remote file at offset %d instead of %d: %s', \is_string($chunk) ? (string) \strlen($chunk) : 'no', $offset, $expected, $source->getLastError()));
                }
                $offset += $expected;
                $buffer = $chunk;
                $position = 0;
            }
            $packet = substr($buffer, $position, $length);
            $position += \strlen($packet);

            return $packet;
        };
    }

    private static function normalize(string $path): string
    {
        $path = (string) preg_replace('#/+#', '/', $path);

        return '/' === $path ? $path : rtrim($path, '/');
    }
}
