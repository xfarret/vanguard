<?php

declare(strict_types=1);

namespace App\Service\Mercure;

use App\Manager\BackupDestinationManager;
use App\Manager\BackupTaskManager;
use App\Manager\RemoteServerManager;
use App\Entity\User;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Mercure\HubInterface;

/**
 * Jeton d'abonnement Mercure d'un utilisateur : il ne donne accès qu'aux topics de ses
 * tâches, serveurs et destinations, comme les autorisations de routes/channels.php.
 * Remplace /broadcasting/auth.
 */
final readonly class SubscriberToken
{
    public function __construct(
        private HubInterface $hub,
        private BackupTaskManager $backupTaskManager,
        private RemoteServerManager $remoteServerManager,
        private BackupDestinationManager $backupDestinationManager,
    ) {
    }

    public function create(User $user): string
    {
        $factory = $this->hub->getFactory() ?? throw new \LogicException('The Mercure hub has no token factory: set mercure.hubs.default.jwt.');

        return $factory->create([$this->grant($user)]);
    }

    /**
     * Autorisation à passer à Authorization::setCookie(), pour les pages de l'étape 7.
     */
    public function grant(User $user): Grant
    {
        return new Grant([Grant::ACTION_SUBSCRIBE], $this->topics($user));
    }

    /**
     * @return list<string>
     */
    public function topics(User $user): array
    {
        $topics = [];
        foreach ($this->backupTaskManager->findIdsForUser($user) as $id) {
            $topics[] = LiveUpdateService::backupTaskTopic($id);
            $topics[] = LiveUpdateService::backupTaskLogTopic($id);
            $topics[] = LiveUpdateService::newBackupTaskLogTopic($id);
        }
        foreach ($this->remoteServerManager->findIdsForUser($user) as $id) {
            $topics[] = LiveUpdateService::remoteServerTopic($id);
        }
        foreach ($this->backupDestinationManager->findIdsForUser($user) as $id) {
            $topics[] = LiveUpdateService::backupDestinationTopic($id);
        }

        return $topics;
    }
}
