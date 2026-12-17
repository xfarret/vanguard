<?php

declare(strict_types=1);

namespace App\Service\Backup;

use App\BackupEngine\Model\BackupRequest;
use App\BackupEngine\Model\DatabaseSettings;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ScriptSettings;
use App\BackupEngine\Model\ServerSettings;
use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\Script;

/**
 * Traduit une tâche de sauvegarde en demande pour le moteur. Les règles sont celles des
 * méthodes de BackupTask et RemoteServer dans Laravel (databaseHost(), hasFileNameAppended()...).
 */
final class BackupRequestFactory
{
    public function create(BackupTask $task): BackupRequest
    {
        $server = $task->getRemoteServer() ?? throw new \LogicException(\sprintf('The backup task %d has no remote server.', (int) $task->getId()));
        $isDatabase = BackupTask::TYPE_DATABASE === $task->getType();
        $database = null;
        if ($isDatabase) {
            $host = $task->getDatabaseHost();
            $type = $task->getDatabaseType();
            $database = new DatabaseSettings(
                name: (string) $task->getDatabaseName(),
                password: (string) $server->getDatabasePassword(),
                username: $server->getDatabaseUsername(),
                type: null !== $type && '' !== $type ? $type : null,
                host: null !== $host && '' !== trim($host) ? trim($host) : null,
                port: $task->getDatabasePort(),
                excludedTables: DatabaseSettings::parseExcludedTables($task->getExcludedDatabaseTables()),
            );
        }

        return new BackupRequest(
            taskId: (int) $task->getId(),
            type: $isDatabase ? BackupRequest::TYPE_DATABASE : BackupRequest::TYPE_FILES,
            server: new ServerSettings($server->getIpAddress(), (int) $server->getPort(), $server->getUsername()),
            destination: $this->destinationSettings($task->getBackupDestination()),
            sourcePath: $task->getSourcePath(),
            database: $database,
            storePath: $task->getStorePath(),
            encryptionPassword: $task->getEncryptionPassword(),
            appendedFileName: $task->getAppendedFileName(),
            maximumBackupsToKeep: $task->getMaximumBackupsToKeep(),
            timezone: $task->getUser()->getTimezone(),
            preBackupScripts: array_map($this->script(...), $task->getPrebackupScripts()),
            postBackupScripts: array_map($this->script(...), $task->getPostbackupScripts()),
        );
    }

    public function destinationSettings(BackupDestination $destination): DestinationSettings
    {
        return new DestinationSettings(
            type: $destination->getType(),
            label: $destination->getLabel(),
            s3AccessKey: $destination->getS3AccessKey(),
            s3SecretKey: $destination->getS3SecretKey(),
            s3BucketName: $destination->getS3BucketName(),
            s3Region: $destination->getCustomS3Region(),
            s3Endpoint: $destination->getCustomS3Endpoint(),
            s3PathStyleEndpoint: $destination->isPathStyleEndpoint(),
            sftpHost: $destination->getSftpHost(),
            sftpPort: $destination->getSftpPort(),
            sftpUsername: $destination->getSftpUsername(),
            sftpPath: $destination->getSftpPath(),
        );
    }

    private function script(Script $script): ScriptSettings
    {
        return new ScriptSettings($script->getId()->toRfc4122(), $script->getLabel(), $script->getScript());
    }
}
