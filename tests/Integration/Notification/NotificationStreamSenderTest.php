<?php

declare(strict_types=1);

namespace App\Tests\Integration\Notification;

use App\Entity\BackupDestination;
use App\Entity\BackupTaskLog;
use App\Entity\NotificationStream;
use App\Notification\NotificationStreamSender;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Notifier\Exception\TransportException;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Requêtes envoyées à chaque service, avec le contenu de NotificationStreamable dans Laravel.
 */
final class NotificationStreamSenderTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const string DISCORD_URL = 'https://discord.com/api/webhooks/126608807316720786/T44a2qhUJuN6UJ92LJ2BPmh6sKt0kEaIm0QohQ8GyVSKoJOsWPtd4lQdCuLWOV6nqDcm';
    private const string SLACK_URL = 'https://hooks.slack.com/services/T00000000/B00000000/XXXXXXXXXXXXXXXXXXXXXXXX';
    private const string TEAMS_URL = 'https://example.webhook.office.com/webhookb2/abc@def/IncomingWebhook/123/456';

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    public function testItSendsADiscordWebhook(): void
    {
        $this->sender(new MockResponse('', ['http_code' => 204]))
            ->send($this->stream(NotificationStream::TYPE_DISCORD, self::DISCORD_URL), $this->log(successful: true));

        self::assertSame(self::DISCORD_URL, $this->requests[0]['url']);
        $body = $this->jsonBody();
        self::assertSame('Vanguard', $body['username']);
        self::assertSame('http://localhost/notification-streams-assets/images/icon.png', $body['avatar_url']);
        self::assertArrayNotHasKey('content', $body);
        $embed = $body['embeds'][0];
        self::assertSame('Nightly Backup Task', $embed['title']);
        self::assertSame('The backup task was successful. Please see the details below for more information about this task.', $embed['description']);
        self::assertSame(3066993, $embed['color']);
        self::assertSame(['name' => 'Backup Type', 'value' => 'Files', 'inline' => true], $embed['fields'][0]);
        self::assertSame(['name' => 'Remote Server', 'value' => 'Web server', 'inline' => true], $embed['fields'][1]);
        self::assertSame(['name' => 'Backup Destination', 'value' => 'Bucket (S3)', 'inline' => true], $embed['fields'][2]);
        self::assertSame(['name' => 'Result', 'value' => 'Success', 'inline' => true], $embed['fields'][3]);
        self::assertSame('Ran at', $embed['fields'][4]['name']);
        self::assertSame('This notification was sent by Vanguard.', $embed['footer']['text']);
    }

    public function testADiscordErrorIsReported(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessageIsOrContains('Invalid Webhook Token');

        $this->sender(new JsonMockResponse(['message' => 'Invalid Webhook Token', 'code' => 50027], ['http_code' => 401]))
            ->send($this->stream(NotificationStream::TYPE_DISCORD, self::DISCORD_URL), $this->log(successful: false));
    }

    public function testItSendsASlackWebhook(): void
    {
        $this->sender(new MockResponse('ok'))
            ->send($this->stream(NotificationStream::TYPE_SLACK, self::SLACK_URL), $this->log(successful: false));

        self::assertSame(self::SLACK_URL, $this->requests[0]['url']);
        $attachment = $this->jsonBody()['attachments'][0];
        self::assertSame('Nightly Backup Task', $attachment['title']);
        self::assertSame('The backup task failed. Please see the details below for more information about this task.', $attachment['text']);
        self::assertSame('danger', $attachment['color']);
        self::assertSame(['title' => 'Result', 'value' => 'Failure', 'short' => true], $attachment['fields'][3]);
        self::assertSame('This notification was sent by Vanguard.', $attachment['footer']);
        self::assertArrayNotHasKey('text', $this->jsonBody());
    }

    public function testASlackErrorIsReported(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessageIsOrContains('Slack webhook failed: invalid_token');

        $this->sender(new MockResponse('invalid_token', ['http_code' => 403]))
            ->send($this->stream(NotificationStream::TYPE_SLACK, self::SLACK_URL), $this->log(successful: true));
    }

    public function testItSendsATeamsWebhook(): void
    {
        $this->sender(new MockResponse('1', ['response_headers' => ['request-id' => 'abc']]))
            ->send($this->stream(NotificationStream::TYPE_TEAMS, self::TEAMS_URL), $this->log(successful: true));

        self::assertSame(self::TEAMS_URL, $this->requests[0]['url']);
        $body = $this->jsonBody();
        self::assertSame('MessageCard', $body['@type']);
        self::assertSame('#00FF00', $body['themeColor']);
        self::assertSame('Nightly Backup Task', $body['summary']);
        $section = $body['sections'][0];
        self::assertSame('Nightly Backup Task', $section['activityTitle']);
        self::assertSame('The backup task was successful. Please see the details below for more information about this task.', $section['activitySubtitle']);
        self::assertSame(['name' => 'Backup Destination', 'value' => 'Bucket (S3)'], $section['facts'][2]);
        self::assertSame('This notification was sent by Vanguard.', $section['text']);
    }

    public function testATeamsErrorIsReported(): void
    {
        $this->expectException(TransportException::class);

        $this->sender(new MockResponse('Bad payload', ['http_code' => 400]))
            ->send($this->stream(NotificationStream::TYPE_TEAMS, self::TEAMS_URL), $this->log(successful: true));
    }

    public function testItSendsAPushoverNotification(): void
    {
        $this->sender(new JsonMockResponse(['status' => 1, 'request' => 'req-1']))
            ->send($this->stream(NotificationStream::TYPE_PUSHOVER, 'app-token', 'user-key'), $this->log(successful: false));

        self::assertSame('https://api.pushover.net/1/messages.json', $this->requests[0]['url']);
        $form = $this->requests[0]['options']['body'];
        self::assertIsString($form);
        parse_str($form, $body);
        self::assertSame('app-token', $body['token']);
        self::assertSame('user-key', $body['user']);
        self::assertSame('Nightly Backup Task: Failure', $body['title']);
        self::assertSame('1', $body['priority']);
        self::assertIsString($body['message']);
        self::assertStringStartsWith("The backup task failed. Details:\nBackup Type: Files\nRemote Server: Web server\nBackup Destination: Bucket (S3)\nRan at: ", $body['message']);
    }

    public function testTheMessageUsesTheLanguageOfTheTaskOwner(): void
    {
        $this->sender(new MockResponse('ok'))
            ->send($this->stream(NotificationStream::TYPE_SLACK, self::SLACK_URL), $this->log(successful: false, language: 'fr'));

        $attachment = $this->jsonBody()['attachments'][0];
        self::assertSame('Tâche de sauvegarde Nightly', $attachment['title']);
        self::assertSame('La tâche de sauvegarde a échoué. Les détails de la tâche figurent ci-dessous.', $attachment['text']);
        self::assertSame(['title' => 'Type de sauvegarde', 'value' => 'Fichiers', 'short' => true], $attachment['fields'][0]);
        self::assertSame(['title' => 'Résultat', 'value' => 'Échec', 'short' => true], $attachment['fields'][3]);
        self::assertSame('Exécutée le', $attachment['fields'][4]['title']);
        self::assertMatchesRegularExpression('/^\d{1,2} \p{L}+ \d{4} à \d{2}:\d{2}:\d{2}$/u', $attachment['fields'][4]['value']);
        self::assertSame('Cette notification a été envoyée par Vanguard.', $attachment['footer']);
    }

    public function testAPushoverMessageUsesTheLanguageOfTheTaskOwner(): void
    {
        $this->sender(new JsonMockResponse(['status' => 1, 'request' => 'req-1']))
            ->send($this->stream(NotificationStream::TYPE_PUSHOVER, 'app-token', 'user-key'), $this->log(successful: true, language: 'de'));

        $form = $this->requests[0]['options']['body'];
        self::assertIsString($form);
        parse_str($form, $body);
        self::assertSame('Sicherungsaufgabe Nightly: Erfolg', $body['title']);
        self::assertIsString($body['message']);
        self::assertStringStartsWith("Die Sicherungsaufgabe war erfolgreich. Details:\nSicherungstyp: Dateien\nRemote-Server: Web server\n", $body['message']);
    }

    public function testATelegramMessageUsesTheLanguageOfTheTaskOwner(): void
    {
        $this->sender(new JsonMockResponse(['ok' => true, 'result' => ['message_id' => 1]]), telegramBotToken: 'bot-token')
            ->send($this->stream(NotificationStream::TYPE_TELEGRAM, '123456'), $this->log(successful: false, language: 'it'));

        self::assertStringStartsWith("L'attività di backup è <b>FALLITA</b>. 😭\nDettagli:\nTipo di backup: File\n", $this->jsonBody()['text']);
    }

    public function testAPushoverErrorIsReported(): void
    {
        $this->expectException(TransportException::class);

        $this->sender(new JsonMockResponse(['status' => 0, 'errors' => ['invalid token']], ['http_code' => 400]))
            ->send($this->stream(NotificationStream::TYPE_PUSHOVER, 'app-token', 'user-key'), $this->log(successful: true));
    }

    public function testItSendsATelegramMessage(): void
    {
        $this->sender(new JsonMockResponse(['ok' => true, 'result' => ['message_id' => 1]]), telegramBotToken: 'bot-token')
            ->send($this->stream(NotificationStream::TYPE_TELEGRAM, '123456'), $this->log(successful: true));

        self::assertSame('https://api.telegram.org/botbot-token/sendMessage', $this->requests[0]['url']);
        $body = $this->jsonBody();
        self::assertSame('123456', $body['chat_id']);
        self::assertSame('HTML', $body['parse_mode']);
        self::assertStringStartsWith("The backup task was <b>SUCCESSFUL</b>. 👌\nDetails:\nBackup Type: Files\n", $body['text']);
    }

    public function testATelegramErrorIsReported(): void
    {
        $this->expectException(TransportException::class);

        $this->sender(new JsonMockResponse(['ok' => false, 'description' => 'chat not found'], ['http_code' => 400]), telegramBotToken: 'bot-token')
            ->send($this->stream(NotificationStream::TYPE_TELEGRAM, '123456'), $this->log(successful: true));
    }

    public function testTelegramNeedsABotToken(): void
    {
        $this->expectExceptionMessageIsOrContains('Telegram bot token is not configured.');

        $this->sender(new MockResponse())
            ->send($this->stream(NotificationStream::TYPE_TELEGRAM, '123456'), $this->log(successful: true));
    }

    public function testAnUnknownTypeIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->sender(new MockResponse())->send($this->stream('carrier_pigeon', 'x'), $this->log(successful: true));
    }

    private function sender(MockResponse $response, string $telegramBotToken = ''): NotificationStreamSender
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return $response;
        });
        $container = self::getContainer();

        return new NotificationStreamSender($client, $container->get(UrlHelper::class), $container->get(Packages::class), $container->get(TranslatorInterface::class), 'Vanguard', $telegramBotToken, $container->getParameter('app.available_languages'));
    }

    private function stream(string $type, string $value, ?string $additionalFieldOne = null): NotificationStream
    {
        return NotificationStreamFactory::createOne(['type' => $type, 'value' => $value, 'additionalFieldOne' => $additionalFieldOne]);
    }

    private function log(bool $successful, string $language = 'en'): BackupTaskLog
    {
        return BackupTaskLogFactory::createOne([
            'backupTask' => BackupTaskFactory::new([
                'user' => UserFactory::new(['language' => $language]),
                'label' => 'Nightly',
                'type' => 'files',
                'remoteServer' => RemoteServerFactory::new(['label' => 'Web server']),
                'backupDestination' => BackupDestinationFactory::new(['label' => 'Bucket', 'type' => BackupDestination::TYPE_S3]),
            ]),
            'successfulAt' => $successful ? new \DateTimeImmutable() : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonBody(): array
    {
        return json_decode((string) $this->requests[0]['options']['body'], true, flags: \JSON_THROW_ON_ERROR);
    }
}
