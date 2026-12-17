<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\PersonalAccessToken;
use App\Tests\Factory\PersonalAccessTokenFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * SendPersonalAccessTokenExpiringSoonTest et CheckVersionTest de Laravel, plus la purge
 * des jetons expirés (sanctum:prune-expired).
 */
final class TokenAndVersionCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::mockTime('2026-12-17 09:00:00');
    }

    public function testOwnersOfTokensExpiringSoonAreNotified(): void
    {
        $user = UserFactory::createOne();
        $soon = PersonalAccessTokenFactory::createOne(['tokenableId' => $user->getId(), 'name' => 'Deploy', 'expiresAt' => new \DateTimeImmutable('2026-12-19 09:00:00')]);
        PersonalAccessTokenFactory::createOne(['tokenableId' => $user->getId(), 'expiresAt' => new \DateTimeImmutable('2026-12-25')]);
        PersonalAccessTokenFactory::createOne(['tokenableId' => $user->getId(), 'expiresAt' => new \DateTimeImmutable('2026-12-18'), 'lastNotificationSentAt' => new \DateTimeImmutable('2026-12-17 08:00:00')]);

        $result = self::runCommand('vanguard:tokens-expiring-soon');

        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('Notifications queued for 1 expiring tokens.', $result->getDisplay());
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $user->getEmail());
        self::assertEmailSubjectContains($email, "Action Required: Your API Token 'Deploy' is Expiring Soon");
        self::getContainer()->get('doctrine')->getManager()->clear();
        $token = self::getContainer()->get('doctrine')->getRepository(PersonalAccessToken::class)->find($soon->getId());
        self::assertEquals(new \DateTimeImmutable('2026-12-17 09:00:00'), $token?->getLastNotificationSentAt());
    }

    public function testNoTokenToNotify(): void
    {
        $result = self::runCommand('vanguard:tokens-expiring-soon');

        self::assertStringContainsString('No tokens requiring notifications.', $result->getDisplay());
        self::assertQueuedEmailCount(0);
    }

    public function testTokensExpiredForMoreThanADayArePruned(): void
    {
        PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-16 08:00:00')]);
        $recent = PersonalAccessTokenFactory::createOne(['expiresAt' => new \DateTimeImmutable('2026-12-16 10:00:00')]);
        $unlimited = PersonalAccessTokenFactory::createOne(['expiresAt' => null]);

        $this->assertCommandIsSuccessful(self::runCommand('vanguard:prune-expired-tokens'));

        $ids = array_map(static fn (PersonalAccessToken $token): ?int => $token->getId(), self::getContainer()->get('doctrine')->getRepository(PersonalAccessToken::class)->findBy([], ['id' => 'ASC']));
        self::assertSame([$recent->getId(), $unlimited->getId()], $ids);
    }

    public function testTheVersionIsReadFromTheVersionFile(): void
    {
        $result = self::runCommand('vanguard:version');

        self::assertStringContainsString('The current version of Vanguard is: '.trim((string) file_get_contents(\dirname(__DIR__, 3).'/VERSION')).'.', $result->getDisplay());
    }

    public function testANewerReleaseIsReported(): void
    {
        self::getContainer()->set('http_client', new MockHttpClient(new JsonMockResponse(['tag_name' => '9.9.9', 'published_at' => '2026-12-01T10:00:00Z'])));

        $result = self::runCommand('vanguard:version', ['--check' => true]);

        self::assertStringContainsString('There is a new version of Vanguard available.', $result->getDisplay());
        self::assertStringContainsString('the latest version is 9.9.9 (released on 2026-12-01T10:00:00Z).', preg_replace('/\s+/', ' ', $result->getDisplay()) ?? '');
    }

    public function testAFailedCheckIsReported(): void
    {
        self::getContainer()->set('http_client', new MockHttpClient(new MockResponse('', ['http_code' => 500])));

        $result = self::runCommand('vanguard:version', ['--check' => true]);

        self::assertStringContainsString('Unable to check the latest version of Vanguard. Please try again later.', $result->getDisplay());
    }
}
