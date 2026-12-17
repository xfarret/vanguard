<?php

declare(strict_types=1);

namespace App\Service\Mercure;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\RemoteServer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Publie sur Mercure ce que Laravel diffusait par Reverb, avec les mêmes données. Un topic
 * privé par ressource remplace chaque canal privé de routes/channels.php. Une publication
 * qui échoue est journalisée et n'interrompt pas la sauvegarde.
 */
final readonly class LiveUpdateService
{
    public function __construct(
        private HubInterface $hub,
        private LoggerInterface $logger,
    ) {
    }

    public static function backupTaskTopic(int $id): string
    {
        return '/backup-tasks/'.$id;
    }

    public static function backupTaskLogTopic(int $id): string
    {
        return '/backup-tasks/'.$id.'/log';
    }

    public static function newBackupTaskLogTopic(int $id): string
    {
        return '/backup-tasks/'.$id.'/logs';
    }

    public static function remoteServerTopic(int $id): string
    {
        return '/remote-servers/'.$id;
    }

    public static function backupDestinationTopic(int $id): string
    {
        return '/backup-destinations/'.$id;
    }

    /**
     * BackupTaskStatusChanged.
     */
    public function backupTaskStatusChanged(BackupTask $task): void
    {
        $this->publish(self::backupTaskTopic((int) $task->getId()), ['status' => $task->getStatus()]);
    }

    /**
     * CreatedBackupTaskLog.
     */
    public function backupTaskLogCreated(BackupTaskLog $log): void
    {
        $this->publish(self::newBackupTaskLogTopic((int) $log->getBackupTask()->getId()), ['logId' => $log->getId()]);
    }

    /**
     * StreamBackupTaskLogEvent : le journal complet de la sauvegarde en cours.
     */
    public function backupTaskLogOutput(BackupTaskLog $log, string $output): void
    {
        $this->publish(self::backupTaskLogTopic((int) $log->getBackupTask()->getId()), ['logOutput' => $output]);
    }

    /**
     * RemoteServerConnectivityStatusChanged.
     */
    public function remoteServerStatusChanged(RemoteServer $server): void
    {
        $this->publish(self::remoteServerTopic((int) $server->getId()), ['connectivityStatus' => $server->getConnectivityStatus()]);
    }

    /**
     * BackupDestinationConnectionCheck.
     */
    public function backupDestinationStatusChanged(BackupDestination $destination): void
    {
        $this->publish(self::backupDestinationTopic((int) $destination->getId()), ['status' => $destination->getStatus()]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function publish(string $topic, array $data): void
    {
        try {
            $this->hub->publish(new Update($topic, json_encode($data, \JSON_THROW_ON_ERROR), private: true));
        } catch (\Throwable $exception) {
            $this->logger->warning('Unable to publish the update of {topic} to Mercure: {error}', ['topic' => $topic, 'error' => $exception->getMessage()]);
        }
    }
}
