<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\BackupTaskLog;
use App\Manager\BackupTaskLogManager;

/**
 * Suppression d'un journal, la seule écriture sur cette ressource.
 *
 * @implements ProcessorInterface<BackupTaskLog, null>
 */
final readonly class BackupTaskLogProcessor implements ProcessorInterface
{
    public function __construct(
        private BackupTaskLogManager $backupTaskLogManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $this->backupTaskLogManager->remove($data);

        return null;
    }
}
