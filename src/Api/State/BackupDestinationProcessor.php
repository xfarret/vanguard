<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Api\Input\BackupDestinationInput;
use App\Api\Resource\BackupDestinationResource;
use App\Entity\BackupDestination;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<BackupDestinationInput|BackupDestination, BackupDestinationResource|null>
 */
final readonly class BackupDestinationProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?BackupDestinationResource
    {
        if ($operation instanceof Delete) {
            \assert($data instanceof BackupDestination);
            $this->entityManager->remove($data);
            $this->entityManager->flush();

            return null;
        }

        \assert($data instanceof BackupDestinationInput);
        $destination = $data->applyTo($data->entity() ?? new BackupDestination()->setUser($this->lookup->user()));
        $this->entityManager->persist($destination);
        $this->entityManager->flush();

        return BackupDestinationResource::fromEntity($destination);
    }
}
