<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\Resource\UserResource;
use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\NotificationStream;
use App\Entity\RemoteServer;
use App\Entity\Tag;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

/**
 * @implements ProviderInterface<UserResource>
 */
final readonly class UserProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private EntityManagerInterface $entityManager,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UserResource
    {
        $user = $this->lookup->user();
        // Début du jour de l'utilisateur, en UTC comme les dates de la base.
        $utc = new \DateTimeZone('UTC');
        $today = $this->clock->now()->setTimezone(new \DateTimeZone($user->getTimezone()))->setTime(0, 0);

        return new UserResource(
            (int) $user->getId(),
            [
                'name' => $user->getName(),
                'first_name' => $user->getFirstName(),
                'last_name' => $user->getLastName(),
                'email' => $user->getEmail(),
                'avatar_url' => \sprintf('https://www.gravatar.com/avatar/%s?s=200', md5(strtolower(trim($user->getGravatarEmail() ?? $user->getEmail())))),
            ],
            [
                'timezone' => $user->getTimezone(),
                'language' => $user->getLanguage(),
                'is_admin' => $this->security->isGranted('ROLE_ADMIN'),
                'weekly_summary_enabled' => $user->isOptedInForWeeklySummary(),
            ],
            [
                'total' => $this->count(BackupTask::class, $user),
                'active' => $this->count(BackupTask::class, $user, 'e.status = :ready', ['ready' => BackupTask::STATUS_READY]),
                'logs' => [
                    'total' => $this->countLogs($user, 'l.finishedAt IS NOT NULL'),
                    'today' => $this->countLogs($user, 'l.createdAt >= :start AND l.createdAt < :end', ['start' => $today->setTimezone($utc), 'end' => $today->modify('+1 day')->setTimezone($utc)]),
                ],
            ],
            [
                'remote_servers' => $this->count(RemoteServer::class, $user),
                'backup_destinations' => $this->count(BackupDestination::class, $user),
                'tags' => $this->count(Tag::class, $user),
                'notification_streams' => $this->count(NotificationStream::class, $user),
            ],
            [
                'account_created' => $user->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            ],
        );
    }

    /**
     * @param class-string           $class
     * @param array<string, mixed>   $parameters
     */
    private function count(string $class, User $user, ?string $condition = null, array $parameters = []): int
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(e.id)')
            ->from($class, 'e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user);
        if (null !== $condition) {
            $query->andWhere($condition);
        }
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function countLogs(User $user, string $condition, array $parameters = []): int
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(l.id)')
            ->from(BackupTaskLog::class, 'l')
            ->innerJoin('l.backupTask', 't')
            ->andWhere('t.user = :user')
            ->andWhere($condition)
            ->setParameter('user', $user);
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }
}
