<?php

declare(strict_types=1);

namespace App\Manager;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Lien entre l'application et la base pour une entité : les contrôleurs, les composants et
 * les services lisent par le Manager, qui appelle le Repository, et écrivent par lui.
 *
 * @template T of object
 */
abstract readonly class AbstractManager
{
    /**
     * @param class-string<T> $entityClass
     */
    public function __construct(
        protected EntityManagerInterface $entityManager,
        private string $entityClass,
    ) {
    }

    /**
     * @return T|null
     */
    public function find(int $id): ?object
    {
        return $this->entityManager->find($this->entityClass, $id);
    }

    /**
     * @param T $entity
     */
    public function save(object $entity): void
    {
        $this->entityManager->persist($entity);
        $this->entityManager->flush();
    }

    /**
     * Suit l'entité sans l'enregistrer : le prochain flush() l'enregistre avec les autres.
     *
     * @param T $entity
     */
    public function persist(object $entity): void
    {
        $this->entityManager->persist($entity);
    }

    /**
     * @param T $entity
     */
    public function remove(object $entity): void
    {
        $this->entityManager->remove($entity);
        $this->entityManager->flush();
    }

    /**
     * Enregistre les modifications des entités déjà suivies.
     */
    public function flush(): void
    {
        $this->entityManager->flush();
    }
}
