<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\NotificationStream;
use App\Tests\Factory\NotificationStreamFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * NotificationStreams/Api/NotificationStreamsAPITest de Laravel.
 */
final class NotificationStreamApiTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    private const array SLACK_STREAM = [
        'label' => 'Updated Stream',
        'type' => NotificationStream::TYPE_SLACK,
        'value' => 'https://hooks.slack.com/services/T00000000/B00000000/XXXXXXXXXXXXXXXXXXXXXXXX',
        'notifications' => ['on_success' => false, 'on_failure' => true],
    ];

    public function testUserCanListTheirNotificationStreams(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-notification-streams']);
        NotificationStreamFactory::createMany(3, ['user' => $user]);

        $client->request('GET', '/api/notification-streams');

        self::assertResponseIsSuccessful();
        $json = self::json($client);
        self::assertSame(['data', 'links', 'meta'], array_keys($json));
        self::assertCount(3, $json['data']);
        self::assertSame(['id', 'user_id', 'label', 'type', 'type_human', 'notifications', 'created_at', 'updated_at'], array_keys($json['data'][0]));
        self::assertSame(['on_success', 'on_failure'], array_keys($json['data'][0]['notifications']));
    }

    public function testUserCannotListNotificationStreamsWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->request('GET', '/api/notification-streams');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanCreateANewNotificationStream(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-notification-streams']);

        $client->jsonRequest('POST', '/api/notification-streams', [
            'label' => 'Test Stream',
            'type' => NotificationStream::TYPE_EMAIL,
            'value' => 'test@example.com',
            'notifications' => ['on_success' => true, 'on_failure' => true],
        ]);

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame(['Test Stream', 'email', 'Email', ['on_success' => true, 'on_failure' => true]], [$data['label'], $data['type'], $data['type_human'], $data['notifications']]);
        $stream = NotificationStreamFactory::repository()->findOneBy(['label' => 'Test Stream', 'user' => $user]);
        self::assertInstanceOf(NotificationStream::class, $stream);
        self::assertSame('test@example.com', $stream->getValue());
    }

    public function testNotificationPreferencesAcceptTheBooleanFormsOfLaravel(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-notification-streams']);

        $client->jsonRequest('POST', '/api/notification-streams', ['notifications' => ['on_success' => '1', 'on_failure' => 0]] + self::SLACK_STREAM);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['on_success' => true, 'on_failure' => false], self::json($client)['data']['notifications']);
    }

    public function testInvalidNotificationPreferencesAreValidationErrors(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-notification-streams']);

        $client->jsonRequest('POST', '/api/notification-streams', ['notifications' => ['on_success' => 'yes']] + self::SLACK_STREAM);

        self::assertResponseStatusCodeSame(422);
        $json = self::json($client);
        self::assertSame(['Validation Error', 'The given data was invalid.'], [$json['error'], $json['message']]);
        self::assertSame(['notifications.on_success', 'notifications.on_failure'], array_keys($json['errors']));
    }

    public function testUserCannotCreateANotificationStreamWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->jsonRequest('POST', '/api/notification-streams', ['label' => 'Test Stream', 'type' => 'email', 'value' => 'test@example.com']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanViewASpecificNotificationStream(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-notification-streams']);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/notification-streams/'.$stream->getId());

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame([$stream->getId(), $stream->getLabel(), 'email'], [$data['id'], $data['label'], $data['type']]);
    }

    public function testUserCannotViewANotificationStreamWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/notification-streams/'.$stream->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanUpdateTheirNotificationStream(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-notification-streams']);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/notification-streams/'.$stream->getId(), self::SLACK_STREAM);

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame(['Updated Stream', 'slack_webhook', 'Slack Webhook', ['on_success' => false, 'on_failure' => true]], [$data['label'], $data['type'], $data['type_human'], $data['notifications']]);
        self::assertSame(self::SLACK_STREAM['value'], $stream->getValue());
    }

    public function testAnUpdateRequiresEveryField(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-notification-streams']);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/notification-streams/'.$stream->getId(), ['label' => 'Updated Stream']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['type', 'value', 'notifications'], array_keys(self::json($client)['errors']));
    }

    public function testUserCannotUpdateANotificationStreamWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/notification-streams/'.$stream->getId(), self::SLACK_STREAM);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanDeleteTheirNotificationStream(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['delete-notification-streams']);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);
        $id = $stream->getId();

        $client->request('DELETE', '/api/notification-streams/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(NotificationStreamFactory::repository()->find($id));
    }

    public function testUserCannotDeleteANotificationStreamWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);

        $client->request('DELETE', '/api/notification-streams/'.$stream->getId());

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function provideRequests(): iterable
    {
        yield 'view' => ['GET', ['view-notification-streams'], 'view'];
        yield 'update' => ['PUT', ['update-notification-streams'], 'update'];
        yield 'delete' => ['DELETE', ['delete-notification-streams'], 'delete'];
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideRequests')]
    public function testAMissingNotificationStreamReturns404(string $method, array $abilities, string $verb): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);

        $client->jsonRequest($method, '/api/notification-streams/9999', ['label' => 'Updated Stream']);

        self::assertResponseStatusCodeSame(404, $verb);
        self::assertSame(['error' => 'Not Found', 'message' => 'Notification stream not found'], self::json($client));
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideRequests')]
    public function testUserCannotUseANotificationStreamBelongingToAnotherUser(string $method, array $abilities, string $verb): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);
        $stream = NotificationStreamFactory::createOne();

        $client->jsonRequest($method, '/api/notification-streams/'.$stream->getId(), ['label' => 'Updated Stream']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => "You are not authorized to {$verb} this notification stream"], self::json($client));
    }
}
