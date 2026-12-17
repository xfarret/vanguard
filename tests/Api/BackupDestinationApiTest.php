<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\BackupDestination;
use App\Tests\Factory\BackupDestinationFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * BackupDestinations/Api/BackupDestinationsAPITest et la partie API de
 * BackupDestinations/Sftp/SftpFormsAndApiTest de Laravel.
 */
final class BackupDestinationApiTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    private const array S3_DESTINATION = [
        'label' => 'Test Backup',
        'type' => 's3',
        's3_access_key' => 'test_access_key',
        's3_secret_key' => 'test_secret_key',
        's3_bucket_name' => 'test-bucket',
        'custom_s3_region' => 'us-west-2',
        'path_style_endpoint' => false,
    ];

    public function testUserWithViewPermissionCanListBackupDestinations(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-destinations']);
        BackupDestinationFactory::createMany(3, ['user' => $user]);
        BackupDestinationFactory::createOne();

        $client->request('GET', '/api/backup-destinations');

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertCount(3, $data);
        self::assertSame(['id', 'user_id', 'label', 'type', 'type_human', 'created_at', 'updated_at', 's3_bucket_name', 'path_style_endpoint', 's3_endpoint'], array_keys($data[0]));
    }

    public function testUserWithoutViewPermissionCannotListBackupDestinations(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-backup-destinations']);

        $client->request('GET', '/api/backup-destinations');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserWithCreatePermissionCanCreateABackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-destinations']);

        $client->jsonRequest('POST', '/api/backup-destinations', self::S3_DESTINATION);

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame(['Test Backup', 's3', 'S3', 'test-bucket', 'us-west-2', false], [$data['label'], $data['type'], $data['type_human'], $data['s3_bucket_name'], $data['s3_region'], $data['path_style_endpoint']]);
        self::assertArrayNotHasKey('s3_access_key', $data);
        self::assertArrayNotHasKey('s3_secret_key', $data);
        $destination = BackupDestinationFactory::repository()->findOneBy(['label' => 'Test Backup', 'user' => $user]);
        self::assertInstanceOf(BackupDestination::class, $destination);
        self::assertSame('test_secret_key', $destination->getS3SecretKey());
    }

    public function testUserWithoutCreatePermissionCannotCreateABackupDestination(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-destinations']);

        $client->jsonRequest('POST', '/api/backup-destinations', self::S3_DESTINATION);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserWithViewPermissionCanViewASpecificBackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-destinations']);
        $destination = BackupDestinationFactory::createOne(['user' => $user, 'customS3Endpoint' => 'https://s3.example.com']);

        $client->request('GET', '/api/backup-destinations/'.$destination->getId());

        self::assertResponseIsSuccessful();
        self::assertSame([
            'id' => $destination->getId(),
            'user_id' => $user->getId(),
            'label' => $destination->getLabel(),
            'type' => 'custom_s3',
            'type_human' => 'Custom S3',
            'created_at' => $destination->getCreatedAt()?->format('Y-m-d\TH:i:s.u\Z'),
            'updated_at' => $destination->getUpdatedAt()?->format('Y-m-d\TH:i:s.u\Z'),
            's3_bucket_name' => 'vanguard-backups',
            'path_style_endpoint' => false,
            's3_endpoint' => 'https://s3.example.com',
        ], self::json($client)['data']);
    }

    public function testUserWithoutViewPermissionCannotViewASpecificBackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-destinations']);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/backup-destinations/'.$destination->getId());

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Access denied due to insufficient permissions. Required token ability scopes: view-backup-destinations'], self::json($client));
    }

    public function testUserWithUpdatePermissionCanUpdateABackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-backup-destinations']);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/backup-destinations/'.$destination->getId(), [
            'label' => 'Updated Backup',
            'type' => 'custom_s3',
            'custom_s3_endpoint' => 'https://custom-s3.example.com',
            's3_access_key' => 'updated_access_key',
            's3_secret_key' => 'updated_secret_key',
            's3_bucket_name' => 'updated-bucket',
            'path_style_endpoint' => true,
        ]);

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame(['Updated Backup', 'updated-bucket', 'https://custom-s3.example.com', true], [$data['label'], $data['s3_bucket_name'], $data['s3_endpoint'], $data['path_style_endpoint']]);
        self::assertSame('updated_secret_key', $destination->getS3SecretKey());
    }

    public function testUserWithoutUpdatePermissionCannotUpdateABackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-destinations']);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/backup-destinations/'.$destination->getId(), ['label' => 'Updated Backup']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserWithDeletePermissionCanDeleteABackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['delete-backup-destinations']);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);
        $id = $destination->getId();

        $client->request('DELETE', '/api/backup-destinations/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(BackupDestinationFactory::repository()->find($id));
    }

    public function testUserWithoutDeletePermissionCannotDeleteABackupDestination(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-destinations']);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);

        $client->request('DELETE', '/api/backup-destinations/'.$destination->getId());

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMissingIds(): iterable
    {
        yield 'identifiant inconnu' => ['999999'];
        yield 'identifiant non numérique' => ['non-existent'];
    }

    #[DataProvider('provideMissingIds')]
    public function testItReturns404ForAMissingBackupDestination(string $id): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-destinations']);

        $client->request('GET', '/api/backup-destinations/'.$id);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Not Found', 'message' => 'Backup destination not found'], self::json($client));
    }

    public function testItReturns401ForAnUnauthenticatedUser(): void
    {
        $client = self::apiClient();
        $destination = BackupDestinationFactory::createOne();

        $client->request('GET', '/api/backup-destinations/'.$destination->getId());

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['message' => 'Unauthenticated.'], self::json($client));
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function provideOtherUserRequests(): iterable
    {
        yield 'view' => ['GET', ['view-backup-destinations'], 'view'];
        yield 'update' => ['PUT', ['update-backup-destinations'], 'update'];
        yield 'delete' => ['DELETE', ['delete-backup-destinations'], 'delete'];
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideOtherUserRequests')]
    public function testItReturns403ForAnotherUsersBackupDestination(string $method, array $abilities, string $verb): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);
        $destination = BackupDestinationFactory::createOne();

        $client->jsonRequest($method, '/api/backup-destinations/'.$destination->getId(), ['label' => 'Updated']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => "You are not authorized to {$verb} this backup destination"], self::json($client));
    }

    public function testValidationErrorsUseTheDefaultLaravelMessage(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-backup-destinations']);

        $client->jsonRequest('POST', '/api/backup-destinations', ['label' => 'S3', 'type' => 's3']);

        self::assertResponseStatusCodeSame(422);
        $json = self::json($client);
        self::assertSame(['s3_access_key', 's3_secret_key', 's3_bucket_name', 'custom_s3_region', 'path_style_endpoint'], array_keys($json['errors']));
        self::assertSame($json['errors']['s3_access_key'][0].' (and 4 more errors)', $json['message']);
    }

    public function testItCreatesAnSftpDestination(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-backup-destinations']);

        $client->jsonRequest('POST', '/api/backup-destinations', [
            'label' => 'Backup server',
            'type' => 'sftp',
            'sftp_host' => 'backup.example.com',
            'sftp_username' => 'backups',
            'sftp_path' => '/srv/backups',
        ]);

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame(['sftp', 'backup.example.com', 22, 'backups', '/srv/backups'], [$data['type'], $data['sftp_host'], $data['sftp_port'], $data['sftp_username'], $data['sftp_path']]);
        self::assertArrayNotHasKey('s3_bucket_name', $data);
    }

    public function testItValidatesTheSftpFields(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-backup-destinations']);

        $client->jsonRequest('POST', '/api/backup-destinations', ['label' => 'Backup server', 'type' => 'sftp', 'sftp_path' => 'relative']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['sftp_host', 'sftp_username', 'sftp_path'], array_keys(self::json($client)['errors']));
    }
}
