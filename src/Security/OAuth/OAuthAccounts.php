<?php

declare(strict_types=1);

namespace App\Security\OAuth;

use App\Entity\User;
use App\Entity\UserConnection;
use App\Repository\UserConnectionRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Lie un compte OAuth à un utilisateur (ConnectionsController de Laravel).
 */
final readonly class OAuthAccounts
{
    public function __construct(
        private UserConnectionRepository $connections,
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private RequestStack $requestStack,
    ) {
    }

    /**
     * Utilisateur à connecter : celui du compte déjà lié, sinon celui qui a la même adresse
     * (le compte est alors lié), sinon un nouvel utilisateur.
     *
     * @return array{User, string|null} l'utilisateur et le message à afficher
     */
    public function userFor(OAuthProfile $profile): array
    {
        $linked = $this->linkedUser($profile);
        if ($linked instanceof User) {
            return [$linked, null];
        }

        $name = ucfirst($profile->provider);
        $user = null === $profile->email ? null : $this->users->findOneBy(['email' => $profile->email]);
        if ($user instanceof User) {
            $this->link($user, $profile);

            return [$user, $name.' account successfully linked and authenticated.'];
        }

        if (null === $profile->email) {
            throw new \UnexpectedValueException(\sprintf('The %s profile has no verified email address.', $name));
        }
        $ip = $this->requestStack->getMainRequest()?->getClientIp();
        $user = new User()
            // Socialite ne donnait que le nom : un profil sans nom échouait dans Laravel.
            ->setName($profile->name ?? $profile->email)
            ->setEmail($profile->email)
            ->setRegistrationIp($ip);
        $this->entityManager->persist($user);
        $this->link($user, $profile);

        return [$user, 'Account created and authenticated via '.$name.'.'];
    }

    public function linkedUser(OAuthProfile $profile): ?User
    {
        return $this->connections->findOneBy(['providerName' => $profile->provider, 'providerUserId' => $profile->id])?->getUser();
    }

    public function link(User $user, OAuthProfile $profile): void
    {
        $connection = new UserConnection()
            ->setUser($user)
            ->setProviderName($profile->provider)
            ->setProviderUserId($profile->id)
            ->setProviderEmail($profile->email)
            ->setAccessToken($profile->accessToken)
            ->setRefreshToken($profile->refreshToken)
            ->setTokenExpiresAt($profile->tokenExpiresAt)
            ->setScopes($profile->scopes);
        $this->entityManager->persist($connection);
        $this->entityManager->flush();
    }
}
