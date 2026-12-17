<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTaskNotificationStream;
use App\Entity\NotificationStream;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BackupTaskNotificationStream>
 */
class BackupTaskNotificationStreamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BackupTaskNotificationStream::class);
    }

    /**
     * Nombre de tâches qui utilisent chaque flux.
     *
     * @param list<NotificationStream> $streams
     *
     * @return array<int, int> identifiant du flux => nombre de tâches
     */
    public function countTasksPerStream(array $streams): array
    {
        if ([] === $streams) {
            return [];
        }

        /** @var list<array{stream: int|string, tasks: int|string}> $rows */
        $rows = $this->createQueryBuilder('l')
            ->select('IDENTITY(l.notificationStream) AS stream', 'COUNT(l.id) AS tasks')
            ->andWhere('l.notificationStream IN (:streams)')
            ->setParameter('streams', $streams)
            ->groupBy('l.notificationStream')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['stream']] = (int) $row['tasks'];
        }

        return $counts;
    }
}
