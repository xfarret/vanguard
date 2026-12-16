<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Deux tâches d'un même serveur distant ne partent jamais à la même minute. Laravel le
 * vérifiait pour l'heure des modes quotidien et hebdomadaire
 * (UniqueScheduledTimePerRemoteServer). La règle couvre aussi le cron personnalisé
 * (décision du 2026-12-16) : aucune exécution commune sur les 366 prochains jours.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueRunTimePerServer extends Constraint
{
    public string $message = 'The scheduled time for this remote server is already taken. Please choose a different time.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
