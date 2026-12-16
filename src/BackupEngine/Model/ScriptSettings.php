<?php

declare(strict_types=1);

namespace App\BackupEngine\Model;

/**
 * Script lancé sur le serveur avant ou après la sauvegarde.
 */
final readonly class ScriptSettings
{
    public function __construct(
        public string $id,
        public string $label,
        public string $script,
    ) {
    }
}
