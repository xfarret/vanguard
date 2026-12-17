<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\PersonalAccessToken;
use App\Tests\Factory\PersonalAccessTokenFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * POST /api/sanctum/token : Auth/AuthenticateDeviceTest de Laravel.
 */
final class DeviceTokenApiTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    private const array CREDENTIALS = ['email' => 'test@example.com', 'password' => 'password', 'device_name' => 'test_device'];

    protected function setUp(): void
    {
        $_SERVER['ENABLE_DEVICE_AUTH_ENDPOINT'] = $_ENV['ENABLE_DEVICE_AUTH_ENDPOINT'] = '1';
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['ENABLE_DEVICE_AUTH_ENDPOINT'], $_ENV['ENABLE_DEVICE_AUTH_ENDPOINT']);
    }

    public function testItAuthenticatesTheUserAndReturnsAToken(): void
    {
        $client = self::apiClient();
        $user = UserFactory::createOne(['email' => 'test@example.com', 'password' => password_hash('password', \PASSWORD_BCRYPT)]);

        $client->jsonRequest('POST', '/api/sanctum/token', self::CREDENTIALS);

        self::assertResponseIsSuccessful();
        $json = self::json($client);
        self::assertSame(['token'], array_keys($json));
        self::assertMatchesRegularExpression('/^\d+\|[A-Za-z0-9]{40}[0-9a-f]{8}$/', $json['token']);
        [$id, $secret] = explode('|', $json['token']);
        self::assertSame(hash('crc32b', substr($secret, 0, 40)), substr($secret, 40));
        $token = PersonalAccessTokenFactory::repository()->find((int) $id);
        self::assertInstanceOf(PersonalAccessToken::class, $token);
        self::assertSame(['test_device', $user->getId(), hash('sha256', $secret), '["*"]'], [$token->getName(), $token->getTokenableId(), $token->getToken(), $token->getAbilities()]);
        self::assertNotNull($token->getMobileAt());
        self::assertQueuedEmailCount(1);
        self::assertEmailSubjectContains(self::getMailerMessage() ?? self::fail('Aucun mail'), 'New Device Login Detected');

        $client->request('GET', '/api/user', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$json['token']]);
        self::assertResponseIsSuccessful();
    }

    public function testItReturns404WhenTheEndpointIsDisabled(): void
    {
        $_SERVER['ENABLE_DEVICE_AUTH_ENDPOINT'] = $_ENV['ENABLE_DEVICE_AUTH_ENDPOINT'] = '0';
        $client = self::apiClient();

        $client->jsonRequest('POST', '/api/sanctum/token', []);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['message' => 'Device authentication endpoint is not available.'], self::json($client));
        self::assertQueuedEmailCount(0);
    }

    public function testMissingFieldsAreValidationErrors(): void
    {
        $client = self::apiClient();

        $client->jsonRequest('POST', '/api/sanctum/token', []);

        self::assertResponseStatusCodeSame(422);
        $json = self::json($client);
        self::assertSame(['email', 'password', 'device_name'], array_keys($json['errors']));
        self::assertSame($json['errors']['email'][0].' (and 2 more errors)', $json['message']);
    }

    public function testAnInvalidEmailIsAValidationError(): void
    {
        $client = self::apiClient();

        $client->jsonRequest('POST', '/api/sanctum/token', ['email' => 'invalid-email'] + self::CREDENTIALS);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['email'], array_keys(self::json($client)['errors']));
        self::assertQueuedEmailCount(0);
    }

    public function testWrongCredentialsAreRefused(): void
    {
        $client = self::apiClient();
        UserFactory::createOne(['email' => 'test@example.com', 'password' => password_hash('password', \PASSWORD_BCRYPT)]);

        $client->jsonRequest('POST', '/api/sanctum/token', ['password' => 'wrong_password'] + self::CREDENTIALS);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['message' => 'The provided credentials are incorrect.', 'errors' => ['email' => ['The provided credentials are incorrect.']]], self::json($client));

        $client->jsonRequest('POST', '/api/sanctum/token', ['email' => 'nonexistent@example.com'] + self::CREDENTIALS);
        self::assertResponseStatusCodeSame(422);
        self::assertQueuedEmailCount(0);
    }

    public function testAnAuthenticatedUserGetsANewToken(): void
    {
        $client = self::apiClient();
        self::actingAs($client, UserFactory::createOne(['email' => 'test@example.com', 'password' => password_hash('password', \PASSWORD_BCRYPT)]));

        $client->jsonRequest('POST', '/api/sanctum/token', ['device_name' => 'another_device'] + self::CREDENTIALS);

        self::assertResponseIsSuccessful();
        self::assertQueuedEmailCount(1);
    }

    public function testAttemptsAreLimited(): void
    {
        $client = self::apiClient();
        for ($i = 0; $i < 5; ++$i) {
            $client->jsonRequest('POST', '/api/sanctum/token', self::CREDENTIALS);
        }

        $client->jsonRequest('POST', '/api/sanctum/token', self::CREDENTIALS);

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['message' => 'Too Many Attempts.'], self::json($client));
    }
}
