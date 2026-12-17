<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use App\Ui\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Utilisateurs inscrits au résumé hebdomadaire (scope Laravel optedInToReceiveSummaryEmails()).
     *
     * @return list<User>
     */
    public function findOptedInToReceiveSummaryEmails(): array
    {
        /** @var list<User> */
        return $this->createQueryBuilder('u')
            ->andWhere('u.weeklySummaryOptInAt IS NOT NULL')
            ->orderBy('u.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Utilisateurs dont les codes de secours 2FA ont plus d'un an (scope Laravel withOutdatedBackupCodes()).
     *
     * @return list<User>
     */
    public function findWithOutdatedBackupCodes(): array
    {
        /** @var list<User> */
        return $this->createQueryBuilder('u')
            ->innerJoin(TwoFactorAuthentication::class, 'tfa', 'ON', 'tfa.authenticatableType = :type AND tfa.authenticatableId = u.id')
            ->andWhere('tfa.recoveryCodesGeneratedAt < :limit')
            ->setParameter('type', User::MORPH_CLASS)
            ->setParameter('limit', $this->clock->now()->modify('-1 year'))
            ->orderBy('u.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Utilisateurs en mode silencieux (scope Laravel withQuietMode()).
     *
     * @return list<User>
     */
    public function findWithQuietMode(): array
    {
        /** @var list<User> */
        return $this->createQueryBuilder('u')
            ->andWhere('u.quietUntil IS NOT NULL')
            ->orderBy('u.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Mode silencieux qui se termine aujourd'hui ou avant : Laravel comparait les dates
     * sans l'heure (whereDate).
     *
     * @return list<User>
     */
    public function findWithQuietModeEndingByToday(): array
    {
        /** @var list<User> */
        return $this->createQueryBuilder('u')
            ->andWhere('u.quietUntil < :tomorrow')
            ->setParameter('tomorrow', $this->clock->now()->modify('tomorrow'))
            ->orderBy('u.id')
            ->getQuery()
            ->getResult();
    }

    /**
     * Utilisateurs dont l'adresse d'inscription, de dernière connexion, ou l'une des deux,
     * est $ip.
     *
     * @param 'registration'|'login'|'both' $searchType
     *
     * @return list<User>
     */
    public function findByIp(string $ip, string $searchType): array
    {
        $query = $this->createQueryBuilder('u')->setParameter('ip', $ip)->orderBy('u.id');
        match ($searchType) {
            'registration' => $query->andWhere('u.registrationIp = :ip'),
            'login' => $query->andWhere('u.mostRecentLoginIp = :ip'),
            'both' => $query->andWhere('u.registrationIp = :ip OR u.mostRecentLoginIp = :ip'),
        };

        /** @var list<User> */
        return $query->getQuery()->getResult();
    }

    /**
     * @return Page<mixed>
     */
    public function paginate(int $page, int $perPage): Page
    {
        return Page::fromQuery($this->createQueryBuilder('u')->orderBy('u.id'), $page, $perPage);
    }
}
