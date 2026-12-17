<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\NotificationStream;
use App\Form\BackupTaskData;
use App\Repository\TaggableRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistrement commun aux formulaires de création et de modification : la tâche, puis
 * ses flux de notification et ses étiquettes (sync() de Laravel).
 */
trait SavesBackupTask
{
    private function save(BackupTask $task, BackupTaskData $data, EntityManagerInterface $entityManager, TaggableRepository $taggables): void
    {
        $data->applyTo($task);

        $selected = array_map(static fn (NotificationStream $stream): ?int => $stream->getId(), $data->notificationStreams);
        foreach ($task->getNotificationStreams() as $stream) {
            if (!\in_array($stream->getId(), $selected, true)) {
                $task->removeNotificationStream($stream);
            }
        }
        foreach ($data->notificationStreams as $stream) {
            $task->addNotificationStream($stream);
        }

        $entityManager->persist($task);
        $entityManager->flush();
        $taggables->sync($task, $data->tags);
    }
}
