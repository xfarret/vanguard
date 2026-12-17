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
     * Abilities par groupe, avec leur nom et leur description, pour le profil.
     */
    public const array GROUPS = [
        'General' => [
            'manage-tags' => ['name' => 'Manage Tags', 'description' => 'Allows managing of tags'],
        ],
        'Backup Destinations' => [
            'view-backup-destinations' => ['name' => 'View Backup Destinations', 'description' => 'Allows viewing backup destinations'],
            'create-backup-destinations' => ['name' => 'Create Backup Destinations', 'description' => 'Allows creating new backup destinations'],
            'update-backup-destinations' => ['name' => 'Update Backup Destinations', 'description' => 'Allows updating existing backup destinations'],
            'delete-backup-destinations' => ['name' => 'Delete Backup Destinations', 'description' => 'Allows deleting backup destinations'],
        ],
        'Remote Servers' => [
            'view-remote-servers' => ['name' => 'View Remote Servers', 'description' => 'Allows viewing remote servers'],
            'create-remote-servers' => ['name' => 'Create Remote Servers', 'description' => 'Allows creating new remote servers'],
            'update-remote-servers' => ['name' => 'Update Remote Servers', 'description' => 'Allows updating existing remote servers'],
            'delete-remote-servers' => ['name' => 'Delete Remote Servers', 'description' => 'Allows deleting remote servers'],
        ],
        'Notification Streams' => [
            'view-notification-streams' => ['name' => 'View Notification Streams', 'description' => 'Allows viewing notification streams'],
            'create-notification-streams' => ['name' => 'Create Notification Streams', 'description' => 'Allows creating new notification streams'],
            'update-notification-streams' => ['name' => 'Update Notification Streams', 'description' => 'Allows updating existing notification streams'],
            'delete-notification-streams' => ['name' => 'Delete Notification Streams', 'description' => 'Allows deleting notification streams'],
        ],
        'Backup Tasks' => [
            'view-backup-tasks' => ['name' => 'View Backup Tasks', 'description' => 'Allows viewing backup tasks'],
            'create-backup-tasks' => ['name' => 'Create Backup Tasks', 'description' => 'Allows creating new backup tasks'],
            'update-backup-tasks' => ['name' => 'Update Backup Tasks', 'description' => 'Allows updating existing backup tasks'],
            'delete-backup-tasks' => ['name' => 'Delete Backup Tasks', 'description' => 'Allows deleting backup tasks'],
            'run-backup-tasks' => ['name' => 'Run Backup Tasks', 'description' => 'Allows the running of backup tasks'],
        ],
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
