<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BackupTask;
use App\Entity\Tag;
use App\Entity\Taggable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Taggable>
 */
class TaggableRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Taggable::class);
    }

    /**
     * @return list<Tag>
     */
    public function tagsOf(BackupTask $task): array
    {
        if (null === $task->getId()) {
            return [];
        }

        /** @var list<Tag> */
        return $this->getEntityManager()->createQueryBuilder()
            ->select('tag')
            ->from(Tag::class, 'tag')
            ->join(Taggable::class, 'link', 'ON', 'link.tag = tag')
            ->andWhere('link.taggableType = :type')
            ->andWhere('link.taggableId = :id')
            ->setParameter('type', Taggable::TYPE_BACKUP_TASK)
            ->setParameter('id', $task->getId())
            ->orderBy('tag.label', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Remplace les étiquettes de la tâche ($backupTask->tags()->sync() de Laravel). La
     * tâche doit déjà avoir un identifiant.
     *
     * @param iterable<Tag> $tags
     */
    public function sync(BackupTask $task, iterable $tags): void
    {
        $entityManager = $this->getEntityManager();
        $kept = [];
        foreach ($tags as $tag) {
            $kept[(int) $tag->getId()] = $tag;
        }

        foreach ($this->findBy(['taggableType' => Taggable::TYPE_BACKUP_TASK, 'taggableId' => $task->getId()]) as $link) {
            $id = (int) $link->getTag()->getId();
            if (isset($kept[$id])) {
                unset($kept[$id]);
            } else {
                $entityManager->remove($link);
            }
        }
        foreach ($kept as $tag) {
            $entityManager->persist(Taggable::forBackupTask($tag, $task));
        }
        $entityManager->flush();
    }
}
