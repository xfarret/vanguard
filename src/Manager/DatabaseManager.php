<?php

declare(strict_types=1);

namespace App\Manager;

use Doctrine\DBAL\Connection;

/**
 * Serveur de base de données de l'application.
 */
final readonly class DatabaseManager
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * Pilote PDO et version du serveur, comme Laravel les lisait sur la connexion PDO.
     *
     * @return array{type: string, version: string}
     */
    public function serverInfo(): array
    {
        $native = $this->connection->getNativeConnection();
        if ($native instanceof \PDO) {
            return [
                'type' => (string) $native->getAttribute(\PDO::ATTR_DRIVER_NAME),
                'version' => (string) $native->getAttribute(\PDO::ATTR_SERVER_VERSION),
            ];
        }

        return ['type' => $this->connection->getDatabasePlatform()::class, 'version' => $this->connection->getServerVersion()];
    }
}
