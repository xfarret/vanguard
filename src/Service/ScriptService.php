<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\BackupTask;
use App\Entity\Script;
use App\Entity\User;
use App\Manager\BackupTaskManager;
use App\Manager\ScriptManager;

readonly class ScriptService
{
    public function __construct(
        private ScriptManager $scriptManager,
        private BackupTaskManager $backupTaskManager,
    ) {
    }

    /**
     * Scripts déjà rattachés à chaque tâche, par type, pour prévenir qu'ils seront remplacés.
     *
     * @return array<int, array<string, string>> identifiant de la tâche => type => libellé
     */
    public function existingAssociations(User $user): array
    {
        $associations = [];
        foreach ($this->backupTaskManager->findForUser($user) as $task) {
            foreach ($task->getScripts() as $script) {
                $associations[(int) $task->getId()][$script->getType()] ??= $script->getLabel();
            }
        }

        return $associations;
    }

    /**
     * Rattache le script aux tâches choisies, à la place du script de même type de chaque
     * tâche, et le détache des autres.
     *
     * @param iterable<BackupTask> $tasks
     */
    public function save(Script $script, iterable $tasks): void
    {
        foreach ($this->backupTaskManager->findWithScript($script) as $task) {
            $task->removeScript($script);
        }

        foreach ($tasks as $task) {
            foreach ($task->getScripts() as $existing) {
                if ($existing->getType() === $script->getType()) {
                    $task->removeScript($existing);
                }
            }
            $task->addScript($script);
        }
        $this->scriptManager->save($script);
    }
}
