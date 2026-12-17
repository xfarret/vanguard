<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * ROLE_ADMIN pour les adresses de ADMIN_EMAIL_ADDRESSES (User::isAdmin() dans Laravel).
 *
 * @extends Voter<string, mixed>
 */
final class AdminVoter extends Voter
{
    public const string ROLE = 'ROLE_ADMIN';

    /** @var list<string> */
    private readonly array $adminEmails;

    public function __construct(
        #[Autowire('%env(ADMIN_EMAIL_ADDRESSES)%')]
        string $adminEmails,
    ) {
        $this->adminEmails = array_values(array_filter(explode(',', $adminEmails), static fn (string $email): bool => '' !== $email));
    }

    /**
     * @return list<string>
     */
    public function adminEmails(): array
    {
        return $this->adminEmails;
    }

    public function isAdmin(User $user): bool
    {
        return \in_array($user->getEmail(), $this->adminEmails, true);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ROLE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $this->isAdmin($user);
    }
}
