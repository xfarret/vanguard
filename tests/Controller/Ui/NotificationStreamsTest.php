<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\NotificationStream;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/NotificationStreams/Livewire de Laravel.
 */
final class NotificationStreamsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    protected function setUp(): void
    {
        $_SERVER['TELEGRAM_BOT_ID'] = $_ENV['TELEGRAM_BOT_ID'] = '123';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['TELEGRAM_BOT_ID'], $_ENV['TELEGRAM_BOT_ID']);
        parent::tearDown();
    }

    public function testThePagesAreRenderedForUsers(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $stream = NotificationStreamFactory::createOne(['user' => $user, 'label' => 'Ops channel', 'type' => NotificationStream::TYPE_SLACK]);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $task->addNotificationStream($stream);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $client->loginUser($user);

        $client->request('GET', '/notification-streams');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Ops channel');
        self::assertSelectorTextContains('main', 'One Task');
        self::assertSelectorTextContains('main', 'Slack Webhook');

        $client->request('GET', '/notification-streams/create');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Email Address');
        self::assertSelectorExists('option[value="telegram"]');

        $client->request('GET', '/notification-streams/edit/'.$stream->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Webhook URL');
        self::assertSelectorTextContains('main', 'Remove Notification Stream');
    }

    public function testTelegramIsOfferedOnlyWithABotId(): void
    {
        $_SERVER['TELEGRAM_BOT_ID'] = $_ENV['TELEGRAM_BOT_ID'] = '';
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/notification-streams/create');

        self::assertSelectorNotExists('option[value="telegram"]');
    }

    public function testTheEditPageIsForbiddenToOtherUsers(): void
    {
        $client = self::createClient();
        $stream = NotificationStreamFactory::createOne();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/notification-streams/edit/'.$stream->getId());

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function provideValidStreams(): iterable
    {
        yield 'e-mail' => [NotificationStream::TYPE_EMAIL, 'notification-email@example.com', []];
        yield 'Discord' => [NotificationStream::TYPE_DISCORD, 'https://discord.com/api/webhooks/1234567890/abcdefghijklmnop', []];
        yield 'Slack' => [NotificationStream::TYPE_SLACK, 'https://hooks.slack.com/services/T00000000/B00000000/XXXXXXXXXXXXXXXXXXXXXXXX', []];
        yield 'Teams' => [NotificationStream::TYPE_TEAMS, 'https://outlook.webhook.office.com/webhookb2/7a8b9c0d-1e2f', []];
        yield 'Telegram' => [NotificationStream::TYPE_TELEGRAM, '123456789', []];
        yield 'Pushover' => [NotificationStream::TYPE_PUSHOVER, 'azGDORePK8gMaC0QOYAMyEEuzJnyUi', ['additionalFieldOne' => 'uQiRzpo4DXghDmr9QzzfQu27cmVRsG']];
    }

    /**
     * @param array<string, string> $extra
     */
    #[DataProvider('provideValidStreams')]
    public function testAUserCanCreateAStream(string $type, string $value, array $extra): void
    {
        self::mockTime('2024-03-01 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->createLiveComponent('NotificationStreams:NotificationStreamForm', client: $client)->actingAs($user);
        $component->set('notification_stream.type', $type);
        $component->submitForm(['notification_stream' => ['label' => 'Test stream', 'value' => $value, 'successNotification' => '1', 'failedNotification' => '1'] + $extra], 'submit');

        self::assertResponseRedirects('/notification-streams');
        $stream = NotificationStreamFactory::repository()->findOneBy(['label' => 'Test stream']);
        self::assertInstanceOf(NotificationStream::class, $stream);
        self::assertSame($type, $stream->getType());
        self::assertSame($value, $stream->getValue());
        self::assertSame($user->getId(), $stream->getUser()->getId());
        self::assertSame('2024-03-01 10:00:00', $stream->getReceiveSuccessfulBackupNotifications()?->format('Y-m-d H:i:s'));
        self::assertSame('2024-03-01 10:00:00', $stream->getReceiveFailedBackupNotifications()?->format('Y-m-d H:i:s'));
        self::assertSame($extra['additionalFieldOne'] ?? null, $stream->getAdditionalFieldOne());
    }

    public function testBothNotificationsCanBeDisabled(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('NotificationStreams:NotificationStreamForm', client: $client)->actingAs(UserFactory::createOne());
        $component->set('notification_stream.failedNotification', false);
        $component->submitForm(['notification_stream' => ['label' => 'Quiet', 'value' => 'quiet@example.com']], 'submit');

        $stream = NotificationStreamFactory::repository()->findOneBy(['label' => 'Quiet']);
        self::assertInstanceOf(NotificationStream::class, $stream);
        self::assertNull($stream->getReceiveSuccessfulBackupNotifications());
        self::assertNull($stream->getReceiveFailedBackupNotifications());
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'champs vides' => ['', NotificationStream::TYPE_EMAIL, '', 'Please enter a label.'];
        yield 'libellé trop long' => [str_repeat('a', 256), NotificationStream::TYPE_EMAIL, 'a@example.com', 'The label must not exceed 255 characters.'];
        yield 'e-mail' => ['Test', NotificationStream::TYPE_EMAIL, 'invalid-email', 'Please enter a valid email address.'];
        yield 'Discord' => ['Test', NotificationStream::TYPE_DISCORD, 'https://invalid-discord-webhook.com', 'Please enter a valid Discord webhook URL.'];
        yield 'Slack' => ['Test', NotificationStream::TYPE_SLACK, 'https://invalid-slack-webhook.com', 'Please enter a valid Slack webhook URL.'];
        yield 'Teams' => ['Test', NotificationStream::TYPE_TEAMS, 'https://invalid-teams-webhook.com', 'Please enter a valid Microsoft Teams Webhook URL.'];
        yield 'Telegram' => ['Test', NotificationStream::TYPE_TELEGRAM, 'abcdef', 'Please enter a valid Telegram ID.'];
        yield 'clé Pushover' => ['Test', NotificationStream::TYPE_PUSHOVER, 'token', 'Please enter a valid Pushover User Key.'];
    }

    #[DataProvider('provideInvalidValues')]
    public function testInvalidValuesAreRefused(string $label, string $type, string $value, string $message): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('NotificationStreams:NotificationStreamForm', client: $client)->actingAs(UserFactory::createOne());
        $component->set('notification_stream.type', $type);

        try {
            $component->submitForm(['notification_stream' => ['label' => $label, 'value' => $value]], 'submit');
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
        NotificationStreamFactory::assert()->empty();
    }

    public function testTheValueFieldFollowsTheType(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('NotificationStreams:NotificationStreamForm', client: $client)->actingAs(UserFactory::createOne());

        $component->set('notification_stream.type', NotificationStream::TYPE_PUSHOVER);
        $html = $component->render()->toString();

        self::assertStringContainsString('API Token', $html);
        self::assertStringContainsString('User Key', $html);
    }

    public function testAUserCanUpdateTheirStream(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $stream = NotificationStreamFactory::createOne(['user' => $user, 'type' => NotificationStream::TYPE_PUSHOVER, 'value' => 'token', 'additionalFieldOne' => 'key']);

        $component = $this->createLiveComponent('NotificationStreams:NotificationStreamForm', ['stream' => $stream], $client)->actingAs($user);
        $component->set('notification_stream.type', NotificationStream::TYPE_EMAIL);
        $component->submitForm(['notification_stream' => ['label' => 'Updated', 'value' => 'updated@example.com']], 'submit');

        self::assertResponseRedirects('/notification-streams');
        NotificationStreamFactory::assert()->exists(['id' => $stream->getId(), 'label' => 'Updated', 'type' => NotificationStream::TYPE_EMAIL, 'value' => 'updated@example.com', 'additionalFieldOne' => null]);
    }

    public function testAnotherUserCannotUpdateAStream(): void
    {
        $client = self::createClient();
        $stream = NotificationStreamFactory::createOne(['label' => 'Original']);

        $component = $this->createLiveComponent('NotificationStreams:NotificationStreamForm', ['stream' => $stream], $client)->actingAs(UserFactory::createOne());
        try {
            $component->submitForm(['notification_stream' => ['label' => 'Hacked']], 'submit');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            NotificationStreamFactory::assert()->exists(['id' => $stream->getId(), 'label' => 'Original']);
        }
    }

    public function testAUserCanRemoveTheirStream(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $this->createLiveComponent('NotificationStreams:RemoveNotificationStream', ['stream' => $stream], $client)->actingAs($user)->call('delete');

        self::assertResponseRedirects('/notification-streams');
        NotificationStreamFactory::assert()->empty();
    }

    public function testAnotherUserCannotRemoveAStream(): void
    {
        $client = self::createClient();
        $stream = NotificationStreamFactory::createOne();

        $component = $this->createLiveComponent('NotificationStreams:RemoveNotificationStream', ['stream' => $stream], $client)->actingAs(UserFactory::createOne());
        try {
            $component->call('delete');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            NotificationStreamFactory::assert()->count(1);
        }
    }
}
