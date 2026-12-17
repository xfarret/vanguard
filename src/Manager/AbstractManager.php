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
    public function __construct(
        protected EntityManagerInterface $entityManager,
    ) {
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
