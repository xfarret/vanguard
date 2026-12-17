<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use App\Entity\UserSuspension;
use App\Message\LiftSuspension;
use App\Tests\Factory\TwoFactorAuthenticationFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\UserSuspensionFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Commandes d'administration des comptes : DisableTwoFactorAuthTest, SuspendUserAccountTest,
 * UnsuspendUsersCommandTest, LiftSuspensionsOnUserJobTest, ResetQuietModeStatusTest et
 * NotifyUsersAboutOldBackupCodesTest de Laravel.
 */
final class AccountCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::mockTime('2026-12-17 10:00:00');
    }

    public function testTwoFactorIsDisabledByAnAdministrator(): void
    {
        $user = UserFactory::createOne(['name' => 'Jane Doe']);
        $this->enableTwoFactor($user);

        $result = self::runCommand('vanguard:disable-two-factor', ['email' => $user->getEmail()]);

        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('Disabled two-factor authentication for Jane Doe.', $result->getDisplay());
        self::assertSame(0, self::getContainer()->get('doctrine')->getRepository(TwoFactorAuthentication::class)->count([]));
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $user->getEmail());
        self::assertEmailSubjectContains($email, 'An admin has disabled your two-factor authentication');
    }

    public function testDisablingTwoFactorNeedsAKnownUserWithTwoFactor(): void
    {
        $result = self::runCommand('vanguard:disable-two-factor', ['email' => 'nobody@example.com']);
        self::assertStringContainsString("A user cannot be found with the email address 'nobody@example.com'", $result->getDisplay());

        $user = UserFactory::createOne(['name' => 'Jane Doe']);
        $result = self::runCommand('vanguard:disable-two-factor', ['email' => $user->getEmail()]);
        self::assertStringContainsString('Jane Doe has not enabled two-factor authentication.', $result->getDisplay());
        self::assertQueuedEmailCount(0);
    }

    public function testAUserAccountIsSuspended(): void
    {
        $user = UserFactory::createOne();

        $result = self::runCommand('vanguard:disable-user-account', ['user' => (string) $user->getId()]);

        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('User account has been suspended and all sessions cleared.', $result->getDisplay());
        $suspension = self::getContainer()->get('doctrine')->getRepository(UserSuspension::class)->findOneBy(['user' => $user->getId()]);
        self::assertInstanceOf(UserSuspension::class, $suspension);
        self::assertNull($suspension->getSuspendedUntil());
        self::assertSame('Manual Suspension', $suspension->getSuspendedReason());
        self::assertSame('This suspension was performed with an Artisan Command.', $suspension->getPrivateNote());
    }

    public function testSuspensionsAreRefusedForInvalidUsers(): void
    {
        self::assertStringContainsString('The value provided is not an id.', self::runCommand('vanguard:disable-user-account', ['user' => 'abc'])->getDisplay());
        self::assertStringContainsString('User with ID 999 not found.', self::runCommand('vanguard:disable-user-account', ['user' => '999'])->getDisplay());

        $admin = UserFactory::createOne(['email' => 'admin@example.com']);
        self::assertStringContainsString('Cannot suspend an administrator account.', self::runCommand('vanguard:disable-user-account', ['user' => (string) $admin->getId()])->getDisplay());

        $suspended = UserFactory::createOne();
        UserSuspensionFactory::createOne(['user' => $suspended]);
        self::assertStringContainsString('User account is already suspended.', self::runCommand('vanguard:disable-user-account', ['user' => (string) $suspended->getId()])->getDisplay());
        self::assertSame(1, self::getContainer()->get('doctrine')->getRepository(UserSuspension::class)->count([]));
    }

    public function testSuspensionsEndingByTodayAreLifted(): void
    {
        $notified = UserSuspensionFactory::createOne(['suspendedUntil' => new \DateTimeImmutable('2026-12-17 23:00:00'), 'notifyUserUponSuspensionBeingLiftedAt' => new \DateTimeImmutable('2026-12-01')]);
        $silent = UserSuspensionFactory::createOne(['suspendedUntil' => new \DateTimeImmutable('2026-12-10')]);
        UserSuspensionFactory::createOne(['suspendedUntil' => new \DateTimeImmutable('2026-12-18')]);
        UserSuspensionFactory::createOne(['suspendedUntil' => null]);
        UserSuspensionFactory::createOne(['suspendedUntil' => new \DateTimeImmutable('2026-12-01'), 'liftedAt' => new \DateTimeImmutable('2026-12-01')]);

        $result = self::runCommand('vanguard:unsuspend-users');

        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('Found 2 suspensions to lift.', $result->getDisplay());
        self::assertStringContainsString('Dispatched jobs to lift suspensions.', $result->getDisplay());
        self::assertQueuedMessageCount(2, 'async', LiftSuspension::class);

        self::consumeQueuedMessages('async');

        $repository = self::getContainer()->get('doctrine')->getRepository(UserSuspension::class);
        self::assertNotNull($repository->find($notified->getId())?->getLiftedAt());
        self::assertNotNull($repository->find($silent->getId())?->getLiftedAt());
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $notified->getUser()->getEmail());
    }

    public function testNoSuspensionToLift(): void
    {
        $result = self::runCommand('vanguard:unsuspend-users');

        self::assertStringContainsString('Found 0 suspensions to lift.', $result->getDisplay());
        self::assertStringNotContainsString('Dispatched jobs', $result->getDisplay());
    }

    public function testExpiredQuietModesAreReset(): void
    {
        $today = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('2026-12-17')]);
        $past = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('2026-12-01')]);
        $future = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('2026-12-18')]);

        $result = self::runCommand('vanguard:reset-quiet-mode');

        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('Starting to reset expired quiet modes...', $result->getDisplay());
        self::assertStringContainsString('Quiet mode reset for user: '.$today->getEmail(), $result->getDisplay());
        self::assertStringContainsString('Quiet mode reset for 2 users.', $result->getDisplay());
        self::assertNull($this->reload($today)->getQuietUntil());
        self::assertNull($this->reload($past)->getQuietUntil());
        self::assertNotNull($this->reload($future)->getQuietUntil());
        self::assertQueuedEmailCount(2);
        self::assertEmailSubjectContains(self::getMailerMessage() ?? throw new \LogicException(), 'Your Quiet Mode period has ended');
    }

    public function testUsersWithBackupCodesOlderThanAYearAreNotified(): void
    {
        $old = UserFactory::createOne();
        $this->enableTwoFactor($old, new \DateTimeImmutable('2025-12-01'));
        $recent = UserFactory::createOne();
        $this->enableTwoFactor($recent, new \DateTimeImmutable('2026-06-01'));

        $this->assertCommandIsSuccessful(self::runCommand('vanguard:notify-old-backup-codes'));

        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $old->getEmail());
    }

    private function enableTwoFactor(User $user, ?\DateTimeImmutable $codesGeneratedAt = null): void
    {
        TwoFactorAuthenticationFactory::createOne([
            'authenticatableId' => $user->getId(),
            'enabledAt' => new \DateTimeImmutable('2025-01-01'),
            'recoveryCodesGeneratedAt' => $codesGeneratedAt ?? new \DateTimeImmutable('2026-12-01'),
        ]);
    }

    private function reload(User $user): User
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->find(User::class, $user->getId()) ?? throw new \LogicException();
    }
}
