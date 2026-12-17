<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Api\State\UserProvider;

/**
 * GET /api/user : l'utilisateur du jeton et ses compteurs (UserResource de Laravel).
 * Écart voulu : logs.today compte les journaux du jour dans le fuseau de l'utilisateur.
 */
#[ApiResource(
    shortName: 'User',
    operations: [new Get(uriTemplate: '/user', uriVariables: [])],
    provider: UserProvider::class,
)]
final readonly class UserResource
{
    /**
     * @param array{name: string, first_name: string, last_name: string, email: string, avatar_url: string}       $personalInfo
     * @param array{timezone: string, language: string, is_admin: bool, weekly_summary_enabled: bool}               $accountSettings
     * @param array{total: int, active: int, logs: array{total: int, today: int}}                                   $backupTasks
     * @param array{remote_servers: int, backup_destinations: int, tags: int, notification_streams: int}           $relatedEntities
     * @param array{account_created: ?string}                                                                       $timestamps
     */
    public function __construct(
        public int $id,
        public array $personalInfo,
        public array $accountSettings,
        public array $backupTasks,
        public array $relatedEntities,
        public array $timestamps,
    ) {
    }
}
