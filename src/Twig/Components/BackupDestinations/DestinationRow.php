<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupDestinations;

use App\Connection\ConnectionChecks;
use App\Entity\BackupDestination;
use App\Message\CheckBackupDestinationConnection;
use App\Security\OwnerVoter;
use App\Twig\Components\Toasts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Ligne de la liste des destinations, avec le bouton de test de connexion (Livewire
 * IndexItem et CheckConnectionButton). Le sujet Mercure de la destination redessine la
 * ligne quand le statut change.
 */
#[AsLiveComponent]
final class DestinationRow
{
    use DefaultActionTrait;
    use Toasts;

    #[LiveProp]
    public BackupDestination $destination;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function canCheckConnection(): bool
    {
        return ConnectionChecks::supportsBackupDestination($this->destination);
    }

    #[LiveAction]
    public function checkConnection(EntityManagerInterface $entityManager, MessageBusInterface $bus, TranslatorInterface $translator): void
    {
        if (!$this->authorization->isGranted(OwnerVoter::VIEW, $this->destination)) {
            throw new AccessDeniedException();
        }

        $this->destination->setStatus(BackupDestination::STATUS_CHECKING);
        $entityManager->flush();
        if ($this->canCheckConnection()) {
            $bus->dispatch(new CheckBackupDestinationConnection((int) $this->destination->getId()));
        }
        $this->toast('info', $translator->trans('Performing a connectivity check.'));
    }

    /**
     * Message Mercure BackupDestinationConnectionCheck.
     */
    #[LiveAction]
    public function statusChanged(TranslatorInterface $translator): void
    {
        if (BackupDestination::STATUS_REACHABLE === $this->destination->getStatus()) {
            $this->toast('success', $translator->trans('The connection to the backup destination has been established.'));
        } else {
            $this->toast('error', $translator->trans('The connection to the backup destination could not be established. Please check the credentials.'));
        }
    }
}
