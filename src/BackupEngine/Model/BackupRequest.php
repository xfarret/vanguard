<?php

declare(strict_types=1);

namespace App\BackupEngine\Model;

/**
 * Tout ce dont le moteur a besoin pour une sauvegarde. Construit par l'application à
 * partir d'une tâche de sauvegarde : le moteur ne connaît ni la base ni les entités.
 */
final readonly class BackupRequest
{
    public const string TYPE_FILES = 'files';
    public const string TYPE_DATABASE = 'database';

    /**
     * @param list<ScriptSettings> $preBackupScripts
     * @param list<ScriptSettings> $postBackupScripts
     * @param int                  $maximumBackupsToKeep 0 : pas de rotation
     * @param string               $timezone             fuseau des horodatages du journal (celui de l'utilisateur)
     */
    public function __construct(
        public int $taskId,
        public string $type,
        public ServerSettings $server,
        public DestinationSettings $destination,
        public ?string $sourcePath = null,
        public ?DatabaseSettings $database = null,
        public ?string $storePath = null,
        #[\SensitiveParameter]
        public ?string $encryptionPassword = null,
        public ?string $appendedFileName = null,
        public int $maximumBackupsToKeep = 0,
        public string $timezone = 'UTC',
        public array $preBackupScripts = [],
        public array $postBackupScripts = [],
    ) {
    }

    public function hasEncryption(): bool
    {
        return null !== $this->encryptionPassword && '' !== $this->encryptionPassword;
    }

    public function isRotatingBackups(): bool
    {
        return $this->maximumBackupsToKeep > 0;
    }
}
