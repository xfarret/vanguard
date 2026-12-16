<?php

declare(strict_types=1);

namespace App\BackupEngine;

use App\BackupEngine\Model\ScriptSettings;

/**
 * Suit une sauvegarde en cours. Implémenté par l'application : enregistrement du journal
 * de la tâche, diffusion en direct, résultat des scripts.
 */
interface BackupObserver
{
    /**
     * Le journal de la sauvegarde a changé. $output est le journal complet depuis le début.
     */
    public function onOutput(string $output): void;

    /**
     * Le serveur distant a répondu : la connexion SSH est établie.
     */
    public function onServerReachable(): void;

    public function onScriptFinished(ScriptSettings $script, string $output, bool $successful): void;

    /**
     * Appelé régulièrement pendant les étapes longues, pour signaler que la sauvegarde
     * tourne toujours (colonne last_script_update_at dans Laravel).
     */
    public function onProgress(): void;
}
