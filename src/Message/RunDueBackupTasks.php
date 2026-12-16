<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Envoyé chaque minute par le schedule « backups ». Porte la minute prévue, pas l'heure
 * de traitement : une minute rattrapée après un arrêt du worker lance les tâches de
 * cette minute-là.
 */
final readonly class RunDueBackupTasks
{
    public function __construct(public \DateTimeImmutable $minute)
    {
    }
}
