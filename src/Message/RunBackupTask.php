<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Lance une tâche de sauvegarde, planifiée ou demandée à la main. Routé sur le transport
 * « backups », sans nouvel essai.
 */
final readonly class RunBackupTask
{
    public function __construct(public int $backupTaskId)
    {
    }
}
