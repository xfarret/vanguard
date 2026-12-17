<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Manager\AuditLogManager;

/**
 * Journal d'audit du profil (AuditLogPage de Laravel) : détail d'un journal et export.
 */
readonly class AuditLogService
{
    public const array EXPORT_FORMATS = ['csv', 'json'];

    private const array HIDDEN_FIELDS = ['created_at', 'updated_at', 'user_id', 'id', 'class'];

    private const array ENCRYPTED_FIELDS = [
        'password',
        's3_access_key',
        's3_secret_key',
        's3_bucket_name',
        'custom_s3_endpoint',
        'database_password',
        'token',
        'isolated_username',
        'isolated_password',
    ];

    public function __construct(
        private AuditLogManager $auditLogManager,
    ) {
    }

    /**
     * Changements à afficher (filterContext()) : sans les champs techniques ni les valeurs
     * vides, et « [encrypted] » à la place des champs chiffrés.
     *
     * @return array<string, mixed>
     */
    public static function changes(AuditLog $log): array
    {
        $context = json_decode($log->getContext(), true);
        if (!\is_array($context)) {
            return [];
        }

        $changes = [];
        foreach ($context as $field => $value) {
            $field = (string) $field;
            if (\in_array($field, self::HIDDEN_FIELDS, true)) {
                continue;
            }
            if (\in_array($field, self::ENCRYPTED_FIELDS, true)) {
                $changes[$field] = '[encrypted]';
            } elseif (null !== $value && '' !== $value) {
                $changes[$field] = $value;
            }
        }

        return $changes;
    }

    /**
     * Journaux de la recherche en CSV ou en JSON (exportToCsv() et exportToJson()), dates
     * dans le fuseau de l'utilisateur.
     */
    public function export(User $user, string $search, string $format): string
    {
        $timezone = new \DateTimeZone($user->getTimezone());
        $rows = array_map(static fn (AuditLog $log): array => [
            'action' => $log->getMessage(),
            'user' => $user->getName(),
            'date' => $log->getCreatedAt()->setTimezone($timezone)->format('Y-m-d H:i:s'),
        ], $this->auditLogManager->findForUser($user, $search));

        if ('json' === $format) {
            return json_encode($rows, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT);
        }

        $handle = fopen('php://temp', 'r+');
        if (false === $handle) {
            throw new \RuntimeException('Le flux temporaire de l\'export n\'a pas été ouvert.');
        }
        fputcsv($handle, ['Action', 'User', 'Date'], escape: '');
        foreach ($rows as $row) {
            fputcsv($handle, array_values($row), escape: '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return false === $csv ? '' : $csv;
    }
}
