<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Api\Input\BackupTaskInput;
use App\Api\Resource\BackupTaskResource;
use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<BackupTaskInput|BackupTask, BackupTaskResource|null>
 */
final readonly class BackupTaskProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?BackupTaskResource
    {
        if ($operation instanceof Delete) {
            \assert($data instanceof BackupTask);
            $this->entityManager->remove($data);
            $this->entityManager->flush();

            return null;
        }

        \assert($data instanceof BackupTaskInput);
        $user = $this->lookup->user();
        $server = $this->owned(RemoteServer::class, $data->remoteServerId, $user);
        $destination = $this->owned(BackupDestination::class, $data->backupDestinationId, $user);
        $violations = new ConstraintViolationList();
        if (null === $server) {
            $violations->add(new ConstraintViolation('The selected remote server is invalid.', null, [], $data, 'remoteServerId', $data->remoteServerId));
        }
        if (null === $destination) {
            $violations->add(new ConstraintViolation('The selected backup destination is invalid.', null, [], $data, 'backupDestinationId', $data->backupDestinationId));
        }
        if (null === $server || null === $destination) {
            throw new ValidationException($violations);
        }

        $task = $data->entity() ?? new BackupTask()->setUser($user)->setStatus(BackupTask::STATUS_READY);
        $data->applyTo($task, $server, $destination)->initializeWeeklyDay();
        $this->entityManager->persist($task);
        $this->entityManager->flush();

        return BackupTaskResource::fromEntity($task, $user);
    }

    /**
     * @template T of RemoteServer|BackupDestination
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function owned(string $class, ?int $id, User $user): ?object
    {
        $entity = $this->lookup->find($class, $id);

        return null !== $entity && $entity->getUser() === $user ? $entity : null;
    }
}
