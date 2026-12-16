<?php

declare(strict_types=1);

namespace App\BackupEngine;

/**
 * Réglages du moteur. Les valeurs par défaut sont celles de Laravel (BackupConstants).
 */
final readonly class EngineSettings
{
    public int $longCommandTimeout;

    /**
     * @param int $longCommandTimeout durée maximale, en secondes, d'une commande longue
     *                                (zip, dump, chiffrement) : BACKUP_JOB_TIMEOUT, 60 au moins
     *                                comme dans Laravel
     * @param string $fileNameTimezone   fuseau de l'heure dans le nom des fichiers (APP_TIMEZONE de Laravel)
     */
    public function __construct(
        public int $sshCommandTimeout = 120,
        int $longCommandTimeout = 1800,
        public int $fileSizeLimit = 50 * 1024 * 1024 * 1024,
        public int $zipRetryAttempts = 3,
        public int $retryDelaySeconds = 5,
        public string $fileNameTimezone = 'UTC',
    ) {
        $this->longCommandTimeout = max(60, $longCommandTimeout);
    }
}
