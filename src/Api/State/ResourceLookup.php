<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use App\Api\ApiProblem;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lecture d'une entité de l'utilisateur, comme les contrôleurs d'API de Laravel : null si
 * elle n'existe pas (le provider rend alors le 404 de la ressource), 403 si OwnerVoter refuse.
 */
final readonly class ResourceLookup
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    public function find(string $class, mixed $id): ?object
    {
        return is_numeric($id) ? $this->entityManager->find($class, (int) $id) : null;
    }

    /**
     * Attribut d'OwnerVoter que Laravel vérifiait pour l'opération, et le verbe de ses
     * messages de refus.
     *
     * @return array{string, string}
     */
    public static function permission(Operation $operation): array
    {
        return match (true) {
            $operation instanceof Put => ['update', 'update'],
            $operation instanceof Delete => ['forceDelete', 'delete'],
            default => ['view', 'view'],
        };
    }

    public function denyUnlessGranted(string $attribute, object $subject, ApiProblem $problem): void
    {
        if (!$this->security->isGranted($attribute, $subject)) {
            throw $problem;
        }
    }

    public function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw ApiProblem::message(Response::HTTP_UNAUTHORIZED, 'Unauthenticated.');
        }

        return $user;
    }
}
