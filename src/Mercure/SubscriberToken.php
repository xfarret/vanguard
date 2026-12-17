<?php

declare(strict_types=1);

namespace App\Mercure;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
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
        private EntityManagerInterface $entityManager,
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
        foreach ($this->ids(BackupTask::class, $user) as $id) {
            $topics[] = LiveUpdates::backupTaskTopic($id);
            $topics[] = LiveUpdates::backupTaskLogTopic($id);
            $topics[] = LiveUpdates::newBackupTaskLogTopic($id);
        }
        foreach ($this->ids(RemoteServer::class, $user) as $id) {
            $topics[] = LiveUpdates::remoteServerTopic($id);
        }
        foreach ($this->ids(BackupDestination::class, $user) as $id) {
            $topics[] = LiveUpdates::backupDestinationTopic($id);
        }

        return $topics;
    }

    /**
     * @param class-string $entity
     *
     * @return list<int>
     */
    private function ids(string $entity, User $user): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->entityManager->createQueryBuilder()
            ->select('e.id')
            ->from($entity, 'e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.id')
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(intval(...), $ids);
    }
}
