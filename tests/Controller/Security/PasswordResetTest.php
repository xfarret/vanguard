<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * PasswordResetTest de Laravel.
 */
final class PasswordResetTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;
    use SecurityTestTrait;

    public function testTheResetLinkScreenCanBeRendered(): void
    {
        $client = self::createClient();
        $client->request('GET', '/forgot-password');

        self::assertResponseIsSuccessful();
    }

    public function testAResetLinkCanBeRequested(): void
    {
        $client = self::createClient();
        self::laravelUser(['email' => 'test@example.com']);

        $this->requestLink($client, 'test@example.com');

        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertNotNull($email);
        self::assertEmailHeaderSame($email, 'Subject', 'Reset Password Notification');
        self::assertEmailHtmlBodyContains($email, 'This password reset link will expire in 60 minutes.');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'We have emailed your password reset link.');
    }

    public function testAnUnknownAddressGetsTheSameAnswerWithoutMail(): void
    {
        $client = self::createClient();

        $this->requestLink($client, 'nobody@example.com');

        self::assertQueuedEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'We have emailed your password reset link.');
    }

    public function testThePasswordCanBeResetWithAValidToken(): void
    {
        $client = self::createClient();
        self::clearRateLimiters();
        $user = self::laravelUser(['email' => 'test@example.com']);
        $this->requestLink($client, 'test@example.com');
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        $link = new Crawler((string) $email->getHtmlBody())->selectLink('Reset Password')->attr('href');
        self::assertIsString($link);

        $client->request('GET', $link);
        self::assertResponseRedirects('/reset-password');
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Reset Password')->form([
            'reset_password[plainPassword][first]' => 'new-password',
            'reset_password[plainPassword][second]' => 'new-password',
        ]));

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Your password has been reset.');
        self::submitLogin($client, 'test@example.com', 'new-password');
        self::assertResponseRedirects('/overview');
        self::assertNotSame($user->getPassword(), UserFactory::find($user->getId())->getPassword());
    }

    public function testAnInvalidTokenIsRefused(): void
    {
        $client = self::createClient();

        $client->request('GET', '/reset-password/not-a-valid-token-at-all-0123456789');
        $client->followRedirect();

        self::assertResponseRedirects('/forgot-password');
        $client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'This password reset token is invalid.');
    }

    private function requestLink(KernelBrowser $client, string $email): void
    {
        $crawler = $client->request('GET', '/forgot-password');
        $client->submit($crawler->selectButton('Email Password Reset Link')->form(['forgot_password[email]' => $email]));
    }
}
