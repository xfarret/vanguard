<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Api\Input\BackupTaskInput;
use App\Api\Resource\BackupTaskResource;
use App\Entity\BackupTask;
use App\Manager\BackupDestinationManager;
use App\Manager\BackupTaskManager;
use App\Manager\RemoteServerManager;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<BackupTaskInput|BackupTask, BackupTaskResource|null>
 */
final readonly class BackupTaskProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskManager $backupTaskManager,
        private RemoteServerManager $remoteServerManager,
        private BackupDestinationManager $backupDestinationManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?BackupTaskResource
    {
        if ($operation instanceof Delete) {
            \assert($data instanceof BackupTask);
            $this->backupTaskManager->remove($data);

            return null;
        }

        \assert($data instanceof BackupTaskInput);
        $user = $this->lookup->user();
        $server = null === $data->remoteServerId ? null : $this->remoteServerManager->findOneForUser($data->remoteServerId, $user);
        $destination = null === $data->backupDestinationId ? null : $this->backupDestinationManager->findOneForUser($data->backupDestinationId, $user);
        $violations = new ConstraintViolationList();
        if (!$server instanceof \App\Entity\RemoteServer) {
            $violations->add(new ConstraintViolation('The selected remote server is invalid.', null, [], $data, 'remoteServerId', $data->remoteServerId));
        }
        if (!$destination instanceof \App\Entity\BackupDestination) {
            $violations->add(new ConstraintViolation('The selected backup destination is invalid.', null, [], $data, 'backupDestinationId', $data->backupDestinationId));
        }
        if (!$server instanceof \App\Entity\RemoteServer || !$destination instanceof \App\Entity\BackupDestination) {
            throw new ValidationException($violations);
        }

        $task = $data->entity() ?? new BackupTask()->setUser($user)->setStatus(BackupTask::STATUS_READY);
        $data->applyTo($task, $server, $destination)->initializeWeeklyDay();
        $this->backupTaskManager->save($task);

        return BackupTaskResource::fromEntity($task, $user);
    }
}
