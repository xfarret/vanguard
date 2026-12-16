<?php

declare(strict_types=1);

namespace App\BackupEngine\Model;

/**
 * Serveur distant à sauvegarder, joint en SSH avec la clé de Vanguard.
 */
final readonly class ServerSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $username,
    ) {
    }
}
