<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use App\Security\TwoFactor\Totp;
use App\Security\TwoFactor\TwoFactorAuthentications;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\TwoFactorAuthenticationFactory;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\Profile\TwoFactorManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * 2FA depuis le profil (MFATest, et la partie « profil » de TwoFactorTest).
 */
final class TwoFactorTest extends WebTestCase
{
    use BrowserEventsTrait;
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/mfa');

        self::assertResponseRedirects('/login');
    }

    public function testThePageCanBeVisited(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/mfa');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Enhance your account security by enabling Two-Factor Authentication.');
        self::assertSelectorTextContains('body', 'Configure');
    }

    public function testAUserCanStartTheSetup(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();

        $component = $this->manager($client, $user)->call('startSetup');

        $manager = self::twoFactor($component);
        self::assertSame('setup-app', $manager->currentView);
        self::assertNotEmpty($manager->twoFactorSecret);
        self::assertStringStartsWith('otpauth://totp/', (string) $manager->twoFactorUri);
        $auth = self::authentication($user);
        self::assertSame($manager->twoFactorSecret, $auth->getSharedSecret());
        self::assertNull($auth->getEnabledAt());
        self::assertCount(1, $component->render()->crawler()->filter('[data-controller="qr-code"]'));
    }

    public function testAUserCanEnableTwoFactorWithAValidCode(): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = self::userWithPassword();

        $component = $this->manager($client, $user)->call('startSetup');
        $code = Totp::code(self::authentication($user), Clock::get()->now()->getTimestamp());
        $component->set('verificationCode', $code)->call('enable');

        $manager = self::twoFactor($component);
        self::assertSame('success', $manager->currentView);
        self::assertCount(10, $manager->backupCodes);
        self::assertTrue(self::getContainer()->get(TwoFactorAuthentications::class)->isEnabled($user));
        self::assertNotNull(self::reload($user)->getLastTwoFactorAt());
        self::assertSame('You have enabled two-factor authentication', self::subject());
    }

    public function testAnInvalidCodeDoesNotEnableTwoFactor(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();

        $component = $this->manager($client, $user)->call('startSetup')->set('verificationCode', '000000')->call('enable');

        $manager = self::twoFactor($component);
        self::assertSame('setup-app', $manager->currentView);
        self::assertSame(['verificationCode' => 'The provided two factor authentication code was invalid.'], $manager->errors);
        self::assertStringContainsString('The provided two factor authentication code was invalid.', $component->render()->crawler()->text());
        self::assertFalse(self::getContainer()->get(TwoFactorAuthentications::class)->isEnabled($user));
        self::assertQueuedEmailCount(0);
    }

    public function testAUserCanViewTheBackupCodesAfterConfirmingTheirPassword(): void
    {
        $client = self::createClient();
        $user = self::userWithTwoFactor();

        $component = $this->manager($client, $user)->call('viewBackupCodes');
        self::assertSame('viewBackupCodes', self::twoFactor($component)->confirmationAction);
        $component->set('confirmationPassword', 'password')->call('confirmPassword');

        $manager = self::twoFactor($component);
        self::assertSame('backup-codes', $manager->currentView);
        self::assertSame(['ABCDEFGH', 'IJKLMNOP'], array_column($manager->backupCodes, 'code'));
        self::assertCount(2, $component->render()->crawler()->filter('[data-backup-code]'));
        self::assertSame('You have just viewed your backup codes', self::subject());
    }

    public function testAWrongPasswordDoesNotShowTheBackupCodes(): void
    {
        $client = self::createClient();
        $user = self::userWithTwoFactor();

        $component = $this->manager($client, $user)->call('viewBackupCodes')->set('confirmationPassword', 'wrong-password')->call('confirmPassword');

        $manager = self::twoFactor($component);
        self::assertSame('methods', $manager->currentView);
        self::assertSame([], $manager->backupCodes);
        self::assertSame(['confirmationPassword' => 'The password is incorrect.'], $manager->errors);
        self::assertQueuedEmailCount(0);
    }

    public function testAUserCanRegenerateTheBackupCodes(): void
    {
        $client = self::createClient();
        $user = self::userWithTwoFactor();

        $component = $this->manager($client, $user)->call('regenerateBackupCodes');
        self::assertSame('regenerateBackupCodes', self::twoFactor($component)->confirmationAction);
        $component->set('confirmationPassword', 'password')->call('confirmPassword');

        $manager = self::twoFactor($component);
        self::assertSame('backup-codes', $manager->currentView);
        self::assertCount(10, $manager->backupCodes);
        self::assertNotContains('ABCDEFGH', array_column($manager->backupCodes, 'code'));
        self::assertSame(['type' => 'success', 'message' => 'Your backup codes have been regenerated.'], self::dispatchedToast($component->render()));
        self::assertSame('You have regenerated your backup codes', self::subject());
    }

    public function testAUserCanDisableTwoFactor(): void
    {
        $client = self::createClient();
        $user = self::userWithTwoFactor();

        $component = $this->manager($client, $user)->set('confirmationPassword', 'password')->call('disable');

        self::assertSame('methods', self::twoFactor($component)->currentView);
        self::assertFalse(self::getContainer()->get(TwoFactorAuthentications::class)->isEnabled($user));
        self::assertSame(['type' => 'success', 'message' => 'Two-factor authentication has been disabled.'], self::dispatchedToast($component->render()));
        self::assertSame('Your two factor authentication has been disabled', self::subject());
    }

    public function testAWrongPasswordDoesNotDisableTwoFactor(): void
    {
        $client = self::createClient();
        $user = self::userWithTwoFactor();

        $component = $this->manager($client, $user)->set('confirmationPassword', 'wrong-password')->call('disable');

        self::assertSame(['confirmationPassword' => 'The password is incorrect.'], self::twoFactor($component)->errors);
        self::assertTrue(self::getContainer()->get(TwoFactorAuthentications::class)->isEnabled($user));
        self::assertQueuedEmailCount(0);
    }

    public function testAUserCanDownloadTheBackupCodes(): void
    {
        $client = self::createClient();
        $client->loginUser(self::userWithTwoFactor());

        $client->request('GET', '/profile/mfa/backup-codes');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=vanguard-backup-codes.txt');
        self::assertSame("Your Vanguard Backup Codes:\n\nABCDEFGH\nIJKLMNOP (Used)\n", $client->getResponse()->getContent());
    }

    public function testThereIsNothingToDownloadWithoutTwoFactor(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/mfa/backup-codes');

        self::assertResponseStatusCodeSame(404);
    }

    private function manager(KernelBrowser $client, User $user): TestLiveComponent
    {
        return $this->createLiveComponent('Profile:TwoFactorManager', client: $client)->actingAs($user);
    }

    private static function twoFactor(TestLiveComponent $component): TwoFactorManager
    {
        $manager = $component->component();
        self::assertInstanceOf(TwoFactorManager::class, $manager);

        return $manager;
    }

    private static function userWithPassword(): User
    {
        return UserFactory::createOne(['password' => password_hash('password', \PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    private static function userWithTwoFactor(): User
    {
        $user = self::userWithPassword();
        TwoFactorAuthenticationFactory::createOne([
            'authenticatableId' => $user->getId(),
            'sharedSecret' => self::SECRET,
            'enabledAt' => new \DateTimeImmutable('-1 month'),
            'recoveryCodes' => json_encode([['code' => 'ABCDEFGH', 'used_at' => null], ['code' => 'IJKLMNOP', 'used_at' => '2024-01-01T00:00:00.000000Z']], \JSON_THROW_ON_ERROR),
        ]);

        return $user;
    }

    private static function authentication(User $user): TwoFactorAuthentication
    {
        $auth = self::getContainer()->get(TwoFactorAuthentications::class)->find($user);
        self::assertInstanceOf(TwoFactorAuthentication::class, $auth);

        return $auth;
    }

    private static function reload(User $user): User
    {
        $reloaded = UserFactory::repository()->find($user->getId());
        self::assertInstanceOf(User::class, $reloaded);

        return $reloaded;
    }

    private static function subject(): string
    {
        self::assertQueuedEmailCount(1);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        return (string) $message->getSubject();
    }
}
