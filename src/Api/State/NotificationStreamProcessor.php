<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Api\Input\NotificationStreamInput;
use App\Api\Resource\NotificationStreamResource;
use App\Entity\NotificationStream;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<NotificationStreamInput|NotificationStream, NotificationStreamResource|null>
 */
final readonly class NotificationStreamProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?NotificationStreamResource
    {
        if ($operation instanceof Delete) {
            \assert($data instanceof NotificationStream);
            $this->entityManager->remove($data);
            $this->entityManager->flush();

            return null;
        }

        \assert($data instanceof NotificationStreamInput);
        $stream = $context['read_data'] ?? null;
        $stream = $data->applyTo($stream instanceof NotificationStream ? $stream : new NotificationStream()->setUser($this->lookup->user()));
        $this->entityManager->persist($stream);
        $this->entityManager->flush();

        return NotificationStreamResource::fromEntity($stream);
    }
}
