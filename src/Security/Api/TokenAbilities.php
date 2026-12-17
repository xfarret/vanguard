<?php

declare(strict_types=1);

namespace App\Security\Api;

/**
 * Abilities des jetons d'API (abilities de Sanctum, choisies dans le profil). Le pare-feu
 * de l'API les donne comme scopes OAuth2 : access_control les demande avec OAUTH2_SCOPE().
 */
final class TokenAbilities
{
    public const array ALL = [
        'manage-tags',
        'view-backup-destinations',
        'create-backup-destinations',
        'update-backup-destinations',
        'delete-backup-destinations',
        'view-remote-servers',
        'create-remote-servers',
        'update-remote-servers',
        'delete-remote-servers',
        'view-notification-streams',
        'create-notification-streams',
        'update-notification-streams',
        'delete-notification-streams',
        'view-backup-tasks',
        'create-backup-tasks',
        'update-backup-tasks',
        'delete-backup-tasks',
        'run-backup-tasks',
    ];

    /**
     * Scopes d'un jeton, depuis la colonne abilities (tableau JSON). « * » (jetons de
     * l'application mobile) donne toutes les abilities, comme tokenCan() de Sanctum.
     *
     * @return list<string>
     */
    public static function scopes(?string $abilities): array
    {
        $decoded = json_decode($abilities ?? '[]', true);
        if (!\is_array($decoded)) {
            return [];
        }
        $scopes = array_values(array_filter($decoded, \is_string(...)));

        return \in_array('*', $scopes, true) ? self::ALL : $scopes;
    }
}
