<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use App\BackupEngine\Ssh\SftpClient;

interface Destination
{
    /**
     * Fichiers dont le nom correspond au motif (fnmatch), du plus récent au plus ancien.
     *
     * @return list<string>
     */
    public function listFiles(string $pattern): array;

    public function deleteFile(string $filePath): void;

    /**
     * Copie un fichier du serveur sauvegardé vers la destination.
     */
    public function upload(SftpClient $source, string $remotePath, string $fileName, ?string $storagePath): bool;
}
