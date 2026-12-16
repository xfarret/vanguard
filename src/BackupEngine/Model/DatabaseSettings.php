<?php

declare(strict_types=1);

namespace App\BackupEngine\Model;

/**
 * Base de données à sauvegarder, sur le serveur distant ou joignable depuis lui.
 */
final readonly class DatabaseSettings
{
    public const string TYPE_MYSQL = 'mysql';
    public const string TYPE_POSTGRESQL = 'postgresql';

    /**
     * @param string|null  $type           null : type détecté sur le serveur (mysql, puis psql)
     * @param list<string> $excludedTables
     */
    public function __construct(
        public string $name,
        #[\SensitiveParameter]
        public string $password,
        public ?string $username = null,
        public ?string $type = null,
        public ?string $host = null,
        public ?int $port = null,
        public array $excludedTables = [],
    ) {
    }

    /**
     * @param string|null $excludedTables liste séparée par des virgules, comme dans la colonne backup_tasks.excluded_database_tables
     *
     * @return list<string>
     */
    public static function parseExcludedTables(?string $excludedTables): array
    {
        if (null === $excludedTables || '' === trim($excludedTables)) {
            return [];
        }

        return array_map(trim(...), explode(',', $excludedTables));
    }
}
