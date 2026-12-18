<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Entity\TwoFactorAuthentication;
use App\Entity\User;
use App\Security\TwoFactor\Totp;
use App\Tests\Factory\TwoFactorAuthenticationFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * TwoFactorTest de Laravel : page two-factor-challenge et règles de EnforceTwoFactor.
 */
final class TwoFactorTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;
    use SecurityTestTrait;

    private KernelBrowser $client;

    /**
     * Un secret par test : un code accepté reste verrouillé dans Redis jusqu'à son
     * expiration, et les identifiants repartent de 1 à chaque lancement des tests.
     */
    private string $secret;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->secret = Totp::randomSecret(20);
        self::mockTime();
        self::clearRateLimiters();
    }

    public function testAUserWithoutTwoFactorIsNotChallenged(): void
    {
        self::laravelUser(['email' => 'test@example.com']);

        self::submitLogin($this->client, 'test@example.com', 'password');

        self::assertResponseRedirects('/overview');
    }

    public function testAUserWithTwoFactorIsChallenged(): void
    {
        $this->userWithTwoFactor(['name' => 'Ada Lovelace']);

        self::submitLogin($this->client, 'test@example.com', 'password');

        self::assertSame('/two-factor-challenge', $this->landingPath());
        self::assertSelectorTextContains('h2', 'Welcome back, Ada!');
        $this->client->request('GET', '/overview');
        self::assertResponseRedirects('/two-factor-challenge');
    }

    public function testAValidCodeCompletesTheLogin(): void
    {
        $user = $this->userWithTwoFactor();

        $this->passwordThenCode($this->currentCode());

        self::assertResponseRedirects('/overview');
        self::assertResponseHasCookie('trusted_device');
        $user = UserFactory::find($user->getId());
        self::assertSame('127.0.0.1', $user->getLastTwoFactorIp());
        self::assertEquals(Clock::get()->now(), $user->getLastTwoFactorAt());
    }

    public function testAnInvalidCodeIsRefused(): void
    {
        $this->userWithTwoFactor();

        $this->passwordThenCode('000000' === $this->currentCode() ? '111111' : '000000');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'The provided two-factor code or recovery code was invalid.');
    }

    public function testACodeCannotBeUsedTwice(): void
    {
        $this->userWithTwoFactor();
        $this->passwordThenCode($this->currentCode());
        self::assertResponseRedirects('/overview');

        $this->client->getCookieJar()->clear();
        $this->passwordThenCode($this->currentCode());
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'The provided two-factor code or recovery code was invalid.');
    }

    public function testAValidRecoveryCodeCompletesTheLoginAndSendsAMail(): void
    {
        $this->userWithTwoFactor(codes: ['ABCDEFGH' => null, 'IJKLMNOP' => null, 'QRSTUVWX' => null, 'YZ012345' => null, '6789ABCD' => null]);

        $this->passwordThenCode('ABCDEFGH');

        self::assertResponseRedirects('/overview');
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'You have consumed a backup code');
        self::assertEmailHtmlBodyContains($email, 'Remaining: 5');
        self::assertEmailHtmlBodyContains($email, 'Used: 1');
    }

    public function testARecoveryCodeCannotBeUsedTwice(): void
    {
        $this->userWithTwoFactor(codes: ['ABCDEFGH' => null, 'IJKLMNOP' => null, 'QRSTUVWX' => null, 'YZ012345' => null, '6789ABCD' => null]);
        $this->passwordThenCode('ABCDEFGH');
        self::assertResponseRedirects('/overview');

        $this->client->getCookieJar()->clear();
        $this->passwordThenCode('ABCDEFGH');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'The provided two-factor code or recovery code was invalid.');
    }

    public function testFewRemainingRecoveryCodesSendAWarning(): void
    {
        $this->userWithTwoFactor(codes: ['ABCDEFGH' => null, 'IJKLMNOP' => null, 'QRSTUVWX' => '2026-01-01T00:00:00.000000Z']);

        $this->passwordThenCode($this->currentCode());

        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'You are running low on backup codes!');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-toaster-target="list"]', 'You only have 2 unused recovery codes left. Consider generating new ones.');
    }

    public function testNoRemainingRecoveryCodeSendsAWarning(): void
    {
        $this->userWithTwoFactor(codes: []);

        $this->passwordThenCode($this->currentCode());

        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'You have no more backup codes!');
    }

    public function testAttemptsAreLimited(): void
    {
        $this->userWithTwoFactor();
        $wrong = '000000' === $this->currentCode() ? '111111' : '000000';
        self::submitLogin($this->client, 'test@example.com', 'password');
        for ($i = 0; $i < 5; ++$i) {
            $this->submitCode($wrong);
        }

        $this->submitCode($this->currentCode());
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Too many attempts.');
    }

    public function testATrustedDeviceIsNotChallengedAgain(): void
    {
        $this->userWithTwoFactor();
        $this->passwordThenCode($this->currentCode());
        $this->logOut();

        self::submitLogin($this->client, 'test@example.com', 'password');

        self::assertSame('/overview', $this->landingPath());
    }

    public function testATrustedDeviceOnAnotherNetworkIsChallenged(): void
    {
        $this->userWithTwoFactor();
        $this->passwordThenCode($this->currentCode());
        $this->logOut();

        $this->client->setServerParameter('REMOTE_ADDR', '10.20.30.40');
        self::submitLogin($this->client, 'test@example.com', 'password');

        self::assertSame('/two-factor-challenge', $this->landingPath());
    }

    public function testATrustedDeviceIsChallengedSixtyDaysAfterTheLastCode(): void
    {
        $user = $this->userWithTwoFactor();
        $this->passwordThenCode($this->currentCode());
        $this->logOut();
        UserFactory::find($user->getId())->setLastTwoFactorAt(new \DateTimeImmutable('-61 days'));
        self::getContainer()->get('doctrine')->getManager()->flush();

        self::submitLogin($this->client, 'test@example.com', 'password');

        self::assertSame('/two-factor-challenge', $this->landingPath());
    }

    public function testARememberedLoginIsChallenged(): void
    {
        $this->userWithTwoFactor();
        self::submitLogin($this->client, 'test@example.com', 'password', remember: true);
        $this->submitCode($this->currentCode());
        $rememberMe = $this->client->getCookieJar()->get('REMEMBERME');
        self::assertInstanceOf(Cookie::class, $rememberMe);

        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set($rememberMe);
        $this->client->request('GET', '/overview');

        self::assertResponseRedirects('/two-factor-challenge');
    }

    public function testAGuestCannotOpenTheChallenge(): void
    {
        $this->client->request('GET', '/two-factor-challenge');

        self::assertResponseRedirects('/login');
    }

    public function testAUserWithoutAPendingChallengeIsRedirected(): void
    {
        $this->client->loginUser(self::laravelUser());

        $this->client->request('GET', '/two-factor-challenge');

        self::assertResponseRedirects('/overview');
    }

    /**
     * @param array<string, mixed>       $attributes
     * @param array<string, string|null> $codes      code => used_at
     */
    private function userWithTwoFactor(array $attributes = [], array $codes = ['ABCDEFGH' => null, 'IJKLMNOP' => null, 'QRSTUVWX' => null, 'YZ012345' => null]): User
    {
        $user = self::laravelUser($attributes + ['email' => 'test@example.com']);
        TwoFactorAuthenticationFactory::createOne([
            'authenticatableId' => $user->getId(),
            'sharedSecret' => $this->secret,
            'enabledAt' => new \DateTimeImmutable('-1 month'),
            'recoveryCodes' => json_encode(array_map(static fn (string $code, ?string $usedAt): array => ['code' => $code, 'used_at' => $usedAt], array_keys($codes), $codes), \JSON_THROW_ON_ERROR),
        ]);

        return $user;
    }

    private function currentCode(): string
    {
        return Totp::code(new TwoFactorAuthentication()->setSharedSecret($this->secret), Clock::get()->now()->getTimestamp());
    }

    private function passwordThenCode(string $code): void
    {
        self::submitLogin($this->client, 'test@example.com', 'password');
        $this->submitCode($code);
    }

    private function submitCode(string $code): void
    {
        $crawler = $this->client->request('GET', '/two-factor-challenge');
        $this->client->submit($crawler->selectButton('Verify and Proceed')->form(['_auth_code' => $code]));
    }

    /**
     * Suit les redirections : form_login renvoie au tableau de bord, puis scheb/2fa
     * renvoie au formulaire si un code est attendu.
     */
    private function landingPath(): string
    {
        while ($this->client->getResponse()->isRedirection()) {
            $this->client->followRedirect();
        }

        return (string) parse_url($this->client->getRequest()->getUri(), \PHP_URL_PATH);
    }

    private function logOut(): void
    {
        $this->client->request('GET', '/overview');
        $this->client->clickLink('Log Out');
    }
}
