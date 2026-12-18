<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<PersonalAccessToken>
 */
class PersonalAccessTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, PersonalAccessToken::class);
    }

    /**
     * Jetons qui expirent dans les 3 jours (scope Laravel expiringWithinThreeDays()).
     *
     * @return list<PersonalAccessToken>
     */
    public function findExpiringWithinThreeDays(): array
    {
        $now = $this->clock->now();

        /** @var list<PersonalAccessToken> */
        return $this->createQueryBuilder('t')
            ->andWhere('t.expiresAt > :now')
            ->andWhere('t.expiresAt <= :limit')
            ->setParameter('now', $now)
            ->setParameter('limit', $now->modify('+'.PersonalAccessToken::NOTIFICATION_START_DAYS.' days'))
            ->getQuery()
            ->getResult();
    }

    /**
     * Jetons qui expirent dans les 3 jours et dont le titulaire n'a pas été prévenu depuis
     * un jour (scope Laravel needingNotification()).
     *
     * @return list<PersonalAccessToken>
     */
    public function findNeedingNotification(): array
    {
        $now = $this->clock->now();

        /** @var list<PersonalAccessToken> */
        return $this->createQueryBuilder('t')
            ->andWhere('t.expiresAt > :now')
            ->andWhere('t.expiresAt <= :limit')
            ->andWhere('t.lastNotificationSentAt IS NULL OR t.lastNotificationSentAt < :lastNotification')
            ->setParameter('now', $now)
            ->setParameter('limit', $now->modify('+'.PersonalAccessToken::NOTIFICATION_START_DAYS.' days'))
            ->setParameter('lastNotification', $now->modify('-'.PersonalAccessToken::NOTIFICATION_INTERVAL_DAYS.' days'))
            ->getQuery()
            ->getResult();
    }

    /**
     * Jeton en clair donné au client, comme PersonalAccessToken::findToken() de Sanctum :
     * « id|secret », ou le secret seul pour les jetons plus anciens.
     */
    public function findByPlainTextToken(#[\SensitiveParameter] string $plainTextToken): ?PersonalAccessToken
    {
        if (!str_contains($plainTextToken, '|')) {
            return $this->findOneBy(['token' => hash('sha256', $plainTextToken)]);
        }

        [$id, $secret] = explode('|', $plainTextToken, 2);
        $token = ctype_digit($id) ? $this->find((int) $id) : null;

        return null !== $token && hash_equals($token->getToken(), hash('sha256', $secret)) ? $token : null;
    }

    /**
     * Propriétaire du jeton, quand c'est un utilisateur (relation polymorphe tokenable).
     */
    public function owner(PersonalAccessToken $token): ?User
    {
        if (User::MORPH_CLASS !== $token->getTokenableType()) {
            return null;
        }

        return $this->getEntityManager()->find(User::class, $token->getTokenableId());
    }

    /**
     * Supprime les jetons expirés depuis plus de $hours heures, comme sanctum:prune-expired.
     */
    public function deleteExpiredBefore(int $hours): int
    {
        return $this->createQueryBuilder('t')
            ->delete()
            ->andWhere('t.expiresAt < :limit')
            ->setParameter('limit', $this->clock->now()->modify(\sprintf('-%d hours', $hours)))
            ->getQuery()
            ->execute();
    }

    /**
     * Jetons de l'utilisateur, les plus récents d'abord (tokens()->latest() de Sanctum).
     *
     * @return list<PersonalAccessToken>
     */
    public function findForUser(User $user): array
    {
        /** @var list<PersonalAccessToken> */
        return $this->createQueryBuilder('t')
            ->andWhere('t.tokenableType = :type')
            ->andWhere('t.tokenableId = :id')
            ->setParameter('type', User::MORPH_CLASS)
            ->setParameter('id', $user->getId())
            ->orderBy('t.createdAt', \SortDirection::Descending)
            ->addOrderBy('t.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function findOneForUser(User $user, int $id): ?PersonalAccessToken
    {
        return $this->findOneBy(['id' => $id, 'tokenableType' => User::MORPH_CLASS, 'tokenableId' => $user->getId()]);
    }
}
