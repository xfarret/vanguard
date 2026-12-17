<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\BackupTaskLog;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Suppression d'un journal, la seule écriture sur cette ressource.
 *
 * @implements ProcessorInterface<BackupTaskLog, null>
 */
final readonly class BackupTaskLogProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $this->entityManager->remove($data);
        $this->entityManager->flush();

        return null;
    }
}
