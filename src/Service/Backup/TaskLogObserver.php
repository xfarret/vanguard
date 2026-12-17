<?php

declare(strict_types=1);

namespace App\Service\Backup;

use App\Service\Mercure\LiveUpdateService;
use App\Manager\BackupTaskManager;
use App\BackupEngine\BackupObserver;
use App\BackupEngine\Model\ScriptSettings;
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\RemoteServer;
use Symfony\Component\Clock\ClockInterface;

/**
 * Enregistre en base ce que le moteur signale pendant une sauvegarde, et diffuse le journal
 * en direct sur Mercure.
 */
final readonly class TaskLogObserver implements BackupObserver
{
    public function __construct(
        private BackupTask $task,
        private BackupTaskLog $log,
        private BackupTaskManager $backupTaskManager,
        private ClockInterface $clock,
        private LiveUpdateService $liveUpdateService,
        private ?\Closure $heartbeat = null,
    ) {
    }

    public function onOutput(string $output): void
    {
        $this->liveUpdateService->backupTaskLogOutput($this->log, $output);
        $this->log->setOutput($output);
        $this->backupTaskManager->flush();
        $this->beat();
    }

    public function onServerReachable(): void
    {
        $server = $this->task->getRemoteServer();
        if ($server instanceof \App\Entity\RemoteServer && RemoteServer::STATUS_ONLINE !== $server->getConnectivityStatus()) {
            $server->setConnectivityStatus(RemoteServer::STATUS_ONLINE);
            $this->backupTaskManager->flush();
        }
    }

    public function onScriptFinished(ScriptSettings $script, string $output, bool $successful): void
    {
        foreach ($this->task->getScripts() as $entity) {
            if ($entity->getId()->toRfc4122() === $script->id) {
                $entity->setOutput($output);
                $entity->setSuccessfulAt($successful ? $this->clock->now() : null);
            }
        }
        $this->backupTaskManager->flush();
    }

    public function onProgress(): void
    {
        $this->task->setLastScriptUpdateAt($this->clock->now());
        $this->backupTaskManager->flush();
        $this->beat();
    }

    private function beat(): void
    {
        if ($this->heartbeat instanceof \Closure) {
            ($this->heartbeat)();
        }
    }
}
