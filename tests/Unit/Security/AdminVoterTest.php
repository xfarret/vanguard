<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\AdminVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * User::isAdmin() de Laravel (UserTest) : ADMIN_EMAIL_ADDRESSES donne ROLE_ADMIN.
 */
final class AdminVoterTest extends TestCase
{
    public function testAListedAddressIsAdministrator(): void
    {
        $voter = new AdminVoter('admin@example.com,root@example.com');
        $user = new User()->setEmail('root@example.com');

        self::assertTrue($voter->isAdmin($user));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new UsernamePasswordToken($user, 'main'), null, ['ROLE_ADMIN']));
    }

    public function testAnotherAddressIsNotAdministrator(): void
    {
        $voter = new AdminVoter('admin@example.com');
        $user = new User()->setEmail('user@example.com');

        self::assertFalse($voter->isAdmin($user));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new UsernamePasswordToken($user, 'main'), null, ['ROLE_ADMIN']));
    }

    public function testAnEmptyListHasNoAdministrator(): void
    {
        self::assertFalse(new AdminVoter('')->isAdmin(new User()->setEmail('')));
    }

    public function testOtherAttributesAreIgnored(): void
    {
        $user = new User()->setEmail('admin@example.com');

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, new AdminVoter('admin@example.com')->vote(new UsernamePasswordToken($user, 'main'), null, ['ROLE_USER']));
    }
}
