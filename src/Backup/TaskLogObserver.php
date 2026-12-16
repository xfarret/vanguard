<?php

declare(strict_types=1);

namespace App\Backup;

use App\BackupEngine\BackupObserver;
use App\BackupEngine\Model\ScriptSettings;
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\RemoteServer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Enregistre en base ce que le moteur signale pendant une sauvegarde. La diffusion en
 * direct du journal (Mercure) viendra à l'étape 4.
 */
final readonly class TaskLogObserver implements BackupObserver
{
    public function __construct(
        private BackupTask $task,
        private BackupTaskLog $log,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private ?\Closure $heartbeat = null,
    ) {
    }

    public function onOutput(string $output): void
    {
        $this->log->setOutput($output);
        $this->entityManager->flush();
        $this->beat();
    }

    public function onServerReachable(): void
    {
        $server = $this->task->getRemoteServer();
        if ($server instanceof \App\Entity\RemoteServer && RemoteServer::STATUS_ONLINE !== $server->getConnectivityStatus()) {
            $server->setConnectivityStatus(RemoteServer::STATUS_ONLINE);
            $this->entityManager->flush();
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
        $this->entityManager->flush();
    }

    public function onProgress(): void
    {
        $this->task->setLastScriptUpdateAt($this->clock->now());
        $this->entityManager->flush();
        $this->beat();
    }

    private function beat(): void
    {
        if ($this->heartbeat instanceof \Closure) {
            ($this->heartbeat)();
        }
    }
}
