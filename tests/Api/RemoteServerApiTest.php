<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\RemoteServer;
use App\Tests\Factory\RemoteServerFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * RemoteServers/Api/RemoteServersAPITest de Laravel.
 */
final class RemoteServerApiTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    private const array SERVER = [
        'label' => 'Test Server',
        'ip_address' => '192.168.1.1',
        'username' => 'testuser',
        'port' => 22,
    ];

    public function testUserCanListTheirRemoteServers(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-remote-servers']);
        RemoteServerFactory::createMany(3, ['user' => $user]);
        RemoteServerFactory::createOne();

        $client->request('GET', '/api/remote-servers');

        self::assertResponseIsSuccessful();
        $json = self::json($client);
        self::assertCount(3, $json['data']);
        self::assertSame(['id', 'user_id', 'label', 'connection', 'status', 'created_at', 'updated_at'], array_keys($json['data'][0]));
        self::assertSame(['ip_address', 'username', 'port', 'database_username', 'is_database_password_set'], array_keys($json['data'][0]['connection']));
        self::assertSame(['connectivity', 'last_connected_at'], array_keys($json['data'][0]['status']));
        self::assertSame(3, $json['meta']['total']);
    }

    public function testUserCannotListRemoteServersWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->request('GET', '/api/remote-servers');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanCreateANewRemoteServer(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-remote-servers']);

        $client->jsonRequest('POST', '/api/remote-servers', self::SERVER + ['database_password' => 'secret']);

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame('Test Server', $data['label']);
        self::assertSame(['ip_address' => '192.168.1.1', 'username' => 'testuser', 'port' => 22, 'database_username' => null, 'is_database_password_set' => true], $data['connection']);
        self::assertSame(['connectivity' => 'unknown', 'last_connected_at' => null], $data['status']);
        $server = RemoteServerFactory::repository()->findOneBy(['ipAddress' => '192.168.1.1', 'user' => $user]);
        self::assertInstanceOf(RemoteServer::class, $server);
        self::assertSame('secret', $server->getDatabasePassword());
        self::assertStringStartsWith('eyJ', (string) self::getContainer()->get(Connection::class)->fetchOne('SELECT database_password FROM remote_servers WHERE id = ?', [$server->getId()]));
    }

    public function testUserCannotCreateARemoteServerWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->jsonRequest('POST', '/api/remote-servers', self::SERVER);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAServerWithoutDatabasePasswordSaysSo(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-remote-servers']);
        $server = RemoteServerFactory::createOne(['user' => $user, 'databasePassword' => null]);

        $client->request('GET', '/api/remote-servers/'.$server->getId());

        self::assertResponseIsSuccessful();
        self::assertFalse(self::json($client)['data']['connection']['is_database_password_set']);
    }

    public function testUserCanViewASpecificRemoteServer(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-remote-servers']);
        $server = RemoteServerFactory::createOne(['user' => $user, 'databasePassword' => 'secret']);

        $client->request('GET', '/api/remote-servers/'.$server->getId());

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame([$server->getId(), $server->getLabel()], [$data['id'], $data['label']]);
        self::assertSame(['ip_address' => $server->getIpAddress(), 'username' => 'vanguard', 'port' => 22, 'database_username' => null, 'is_database_password_set' => true], $data['connection']);
    }

    public function testUserCannotViewARemoteServerWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/remote-servers/'.$server->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanUpdateTheirRemoteServer(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-remote-servers']);
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/remote-servers/'.$server->getId(), ['label' => 'Updated Server', 'ip_address' => '192.168.1.2', 'username' => 'updateduser', 'port' => 2222, 'database_password' => 'newsecret']);

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame('Updated Server', $data['label']);
        self::assertSame(['ip_address' => '192.168.1.2', 'username' => 'updateduser', 'port' => 2222, 'database_username' => null, 'is_database_password_set' => true], $data['connection']);
        self::assertSame('newsecret', $server->getDatabasePassword());
    }

    public function testUserCanUpdateTheirRemoteServerWithoutChangingPassword(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-remote-servers']);
        $server = RemoteServerFactory::createOne(['user' => $user, 'databasePassword' => 'oldsecret']);

        $client->jsonRequest('PUT', '/api/remote-servers/'.$server->getId(), ['label' => 'Updated Server', 'port' => 2222]);

        self::assertResponseIsSuccessful();
        self::assertTrue(self::json($client)['data']['connection']['is_database_password_set']);
        self::assertSame('oldsecret', $server->getDatabasePassword());
        self::assertSame('2222', $server->getPort());
    }

    public function testUserCannotUpdateARemoteServerWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/remote-servers/'.$server->getId(), ['label' => 'Updated Server']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanDeleteTheirRemoteServer(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['delete-remote-servers']);
        $server = RemoteServerFactory::createOne(['user' => $user]);
        $id = $server->getId();

        $client->request('DELETE', '/api/remote-servers/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(RemoteServerFactory::repository()->find($id));
    }

    public function testUserCannotDeleteARemoteServerWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $client->request('DELETE', '/api/remote-servers/'.$server->getId());

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideRequests(): iterable
    {
        yield 'view' => ['GET', ['view-remote-servers']];
        yield 'update' => ['PUT', ['update-remote-servers']];
        yield 'delete' => ['DELETE', ['delete-remote-servers']];
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideRequests')]
    public function testAMissingRemoteServerReturns404(string $method, array $abilities): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);

        $client->jsonRequest($method, '/api/remote-servers/9999', ['label' => 'Updated Server']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Not Found', 'message' => 'Remote server not found'], self::json($client));
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideRequests')]
    public function testUserCannotUseARemoteServerBelongingToAnotherUser(string $method, array $abilities): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);
        $server = RemoteServerFactory::createOne();

        $client->jsonRequest($method, '/api/remote-servers/'.$server->getId(), ['label' => 'Updated Server']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Unauthorized'], self::json($client));
    }

    public function testUpdatingARemoteServerWithAnIpAddressThatAlreadyExistsReturnsAValidationError(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-remote-servers']);
        $existing = RemoteServerFactory::createOne(['user' => $user]);
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/remote-servers/'.$server->getId(), ['ip_address' => $existing->getIpAddress()]);

        self::assertResponseStatusCodeSame(422);
        $json = self::json($client);
        self::assertSame(['Validation Error', 'The given data was invalid.'], [$json['error'], $json['message']]);
        self::assertSame(['ip_address' => ['The ip address has already been taken.']], $json['errors']);
    }

    public function testKeepingItsOwnIpAddressIsNotAnError(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-remote-servers']);
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/remote-servers/'.$server->getId(), ['ip_address' => $server->getIpAddress(), 'label' => 'Renamed']);

        self::assertResponseIsSuccessful();
    }

    public function testUserCanSetADatabaseUsernameOnARemoteServer(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-remote-servers']);

        $client->jsonRequest('POST', '/api/remote-servers', ['ip_address' => '192.168.1.50', 'database_username' => 'backup_user', 'database_password' => 'secret'] + self::SERVER);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('backup_user', self::json($client)['data']['connection']['database_username']);
    }

    public function testADatabaseUsernameWithShellCharactersIsRejected(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-remote-servers']);

        $client->jsonRequest('POST', '/api/remote-servers', ['ip_address' => '192.168.1.51', 'database_username' => 'user"; rm -rf /'] + self::SERVER);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['database_username'], array_keys(self::json($client)['errors']));
    }

    public function testAValueOfTheWrongTypeIsAValidationError(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-remote-servers']);

        $client->jsonRequest('POST', '/api/remote-servers', ['port' => 'twenty-two'] + self::SERVER);

        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('port', self::json($client)['errors']);
    }
}
