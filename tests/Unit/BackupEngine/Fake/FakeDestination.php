<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Fake;

use App\BackupEngine\Destination\Destination;
use App\BackupEngine\Destination\DestinationFactory;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Ssh\SftpClient;

final class FakeDestination implements Destination, DestinationFactory
{
    /** @var list<array{remotePath: string, fileName: string, storagePath: ?string}> */
    public array $uploads = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<string> */
    public array $patterns = [];

    /**
     * @param list<string> $files fichiers déjà présents, du plus récent au plus ancien
     */
    public function __construct(
        public array $files = [],
        public bool $uploadSucceeds = true,
    ) {
    }

    public function create(DestinationSettings $settings, SftpClient $server, ?string $storePath): Destination
    {
        return $this;
    }

    public function listFiles(string $pattern): array
    {
        $this->patterns[] = $pattern;

        return $this->files;
    }

    public function deleteFile(string $filePath): void
    {
        $this->deleted[] = $filePath;
    }

    public function upload(SftpClient $source, string $remotePath, string $fileName, ?string $storagePath): bool
    {
        $this->uploads[] = ['remotePath' => $remotePath, 'fileName' => $fileName, 'storagePath' => $storagePath];

        return $this->uploadSucceeds;
    }
}
