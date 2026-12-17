<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Connection\ConnectionCheckService;
use App\Entity\BackupDestination;
use App\Entity\User;
use App\Form\BackupDestinationData;
use App\Manager\BackupDestinationManager;
use App\Message\CheckBackupDestinationConnection;
use Symfony\Component\Messenger\MessageBusInterface;

readonly class BackupDestinationService
{
    public function __construct(
        private BackupDestinationManager $backupDestinationManager,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * Crée la destination quand $destination est null, sinon la modifie.
     */
    public function save(BackupDestinationData $data, ?BackupDestination $destination, User $user): BackupDestination
    {
        $destination = $data->applyTo($destination ?? new BackupDestination()->setUser($user));
        $this->backupDestinationManager->save($destination);

        return $destination;
    }

    public function canCheckConnection(BackupDestination $destination): bool
    {
        return ConnectionCheckService::supportsBackupDestination($destination);
    }

    public function checkConnection(BackupDestination $destination): void
    {
        $destination->setStatus(BackupDestination::STATUS_CHECKING);
        $this->backupDestinationManager->flush();
        if ($this->canCheckConnection($destination)) {
            $this->bus->dispatch(new CheckBackupDestinationConnection((int) $destination->getId()));
        }
    }
}
