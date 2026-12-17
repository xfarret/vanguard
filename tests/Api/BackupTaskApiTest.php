<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use App\Entity\BackupTask;
use App\Entity\User;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * BackupTasks/Api/BackupTaskApiTest et la partie API de
 * BackupTasks/DatabaseConnection/DatabaseConnectionFieldsTest de Laravel.
 */
final class BackupTaskApiTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    public function testUserCanListTheirBackupTasks(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);
        BackupTaskFactory::createMany(3, ['user' => $user]);
        BackupTaskFactory::createOne();

        $client->request('GET', '/api/backup-tasks');

        self::assertResponseIsSuccessful();
        $json = self::json($client);
        self::assertSame(['data', 'links', 'meta'], array_keys($json));
        self::assertCount(3, $json['data']);
        self::assertSame([
            'id', 'user_id', 'remote_server_id', 'backup_destination_id', 'label', 'description', 'source', 'database_connection',
            'schedule', 'storage', 'notification_streams_count', 'status', 'has_encryption_password', 'last_run_local_time',
            'last_run_utc_time', 'paused_at', 'created_at', 'updated_at',
        ], array_keys($json['data'][0]));
    }

    public function testUserCannotListBackupTasksWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->request('GET', '/api/backup-tasks');

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanCreateANewBackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-tasks']);

        $client->jsonRequest('POST', '/api/backup-tasks', self::taskData($user) + ['time_to_run_at' => '12:00', 'custom_cron_expression' => null]);

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame(['Nightly files', 'Website files'], [$data['label'], $data['description']]);
        self::assertSame(['path' => '/var/www', 'type' => 'files', 'database_name' => null, 'excluded_tables' => null], $data['source']);
        self::assertSame(['frequency' => 'daily', 'scheduled_utc_time' => '12:00', 'scheduled_local_time' => '12:00', 'custom_cron' => null], $data['schedule']);
        self::assertSame(['max_backups' => 5, 'appended_filename' => null, 'path' => '/blah/blah'], $data['storage']);
        self::assertSame(['ready', false, null, null, null], [$data['status'], $data['has_encryption_password'], $data['last_run_local_time'], $data['last_run_utc_time'], $data['paused_at']]);
        $task = BackupTaskFactory::repository()->findOneBy(['label' => 'Nightly files', 'user' => $user]);
        self::assertInstanceOf(BackupTask::class, $task);
        self::assertSame('12:00', $task->getTimeToRunAt());
    }

    public function testUserCanCreateANewBackupTaskWithCustomCronExpression(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-tasks']);

        $client->jsonRequest('POST', '/api/backup-tasks', self::taskData($user) + ['time_to_run_at' => null, 'custom_cron_expression' => '0 0 * * *']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['frequency' => 'daily', 'scheduled_utc_time' => null, 'scheduled_local_time' => null, 'custom_cron' => '0 0 * * *'], self::json($client)['data']['schedule']);
    }

    public function testATimeOrACronExpressionIsRequired(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-tasks']);

        $client->jsonRequest('POST', '/api/backup-tasks', self::taskData($user));

        self::assertResponseStatusCodeSame(422);
        $json = self::json($client);
        self::assertSame('The given data was invalid.', $json['message']);
        self::assertArrayNotHasKey('error', $json);
        self::assertSame(['time_to_run_at', 'custom_cron_expression'], array_keys($json['errors']));
    }

    public function testUserCannotCreateABackupTaskWithoutProperPermission(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: []);

        $client->jsonRequest('POST', '/api/backup-tasks', ['label' => 'Nightly files']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanViewASpecificBackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, UserFactory::createOne(['timezone' => 'Europe/Paris', 'language' => 'fr']), ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne([
            'user' => $user,
            'timeToRunAt' => '12:00',
            'lastRunAt' => new \DateTimeImmutable('2026-03-14 08:05:00', new \DateTimeZone('UTC')),
            'pausedAt' => new \DateTimeImmutable('2026-03-15 10:00:00'),
            'encryptionPassword' => 'secret',
            'appendedFileName' => 'nightly',
        ]);
        $task->addNotificationStream(NotificationStreamFactory::createOne(['user' => $user]));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', '/api/backup-tasks/'.$task->getId());

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame(['frequency' => 'daily', 'scheduled_utc_time' => '12:00', 'scheduled_local_time' => '13:00', 'custom_cron' => null], $data['schedule']);
        self::assertSame(['max_backups' => 5, 'appended_filename' => 'nightly', 'path' => null], $data['storage']);
        self::assertSame(1, $data['notification_streams_count']);
        self::assertTrue($data['has_encryption_password']);
        self::assertSame('14 mars 2026 09:05', $data['last_run_local_time']);
        self::assertSame('2026-03-14T08:05:00.000000Z', $data['last_run_utc_time']);
        self::assertSame('2026-03-15 10:00:00', $data['paused_at']);
    }

    public function testUserCannotViewABackupTaskWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/backup-tasks/'.$task->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanUpdateTheirBackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['update-backup-tasks']);
        $task = BackupTaskFactory::createOne([
            'user' => $user,
            'remoteServer' => RemoteServerFactory::new(['user' => $user]),
            'backupDestination' => BackupDestinationFactory::new(['user' => $user]),
            'timeToRunAt' => '12:00',
        ]);

        $client->jsonRequest('PUT', '/api/backup-tasks/'.$task->getId(), ['label' => 'Updated Task', 'description' => 'Updated description', 'time_to_run_at' => '13:00']);

        self::assertResponseIsSuccessful();
        $data = self::json($client)['data'];
        self::assertSame(['Updated Task', 'Updated description'], [$data['label'], $data['description']]);
        self::assertSame(['frequency' => 'daily', 'scheduled_utc_time' => '13:00', 'scheduled_local_time' => '13:00', 'custom_cron' => null], $data['schedule']);
        self::assertSame('13:00', $task->getTimeToRunAt());
        self::assertSame('/var/www', $task->getSourcePath());
    }

    public function testUserCannotUpdateABackupTaskWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->jsonRequest('PUT', '/api/backup-tasks/'.$task->getId(), ['label' => 'Updated Task']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testUserCanDeleteTheirBackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['delete-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $id = $task->getId();

        $client->request('DELETE', '/api/backup-tasks/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(BackupTaskFactory::repository()->find($id));
    }

    public function testUserCannotDeleteABackupTaskWithoutProperPermission(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: []);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('DELETE', '/api/backup-tasks/'.$task->getId());

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideRequests(): iterable
    {
        yield 'view' => ['GET', ['view-backup-tasks']];
        yield 'update' => ['PUT', ['update-backup-tasks']];
        yield 'delete' => ['DELETE', ['delete-backup-tasks']];
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideRequests')]
    public function testAMissingBackupTaskReturns404(string $method, array $abilities): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);

        $client->jsonRequest($method, '/api/backup-tasks/9999', ['label' => 'Updated Task']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['message' => 'Backup task not found'], self::json($client));
    }

    /**
     * @param list<string> $abilities
     */
    #[DataProvider('provideRequests')]
    public function testUserCannotUseABackupTaskBelongingToAnotherUser(string $method, array $abilities): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: $abilities);
        $task = BackupTaskFactory::createOne();

        $client->jsonRequest($method, '/api/backup-tasks/'.$task->getId(), ['label' => 'Updated Task']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Unauthorized'], self::json($client));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideInvalidRelations(): iterable
    {
        yield 'serveur inconnu' => ['remote_server_id', false];
        yield 'destination inconnue' => ['backup_destination_id', false];
        yield 'serveur d\'un autre utilisateur' => ['remote_server_id', true];
        yield 'destination d\'un autre utilisateur' => ['backup_destination_id', true];
    }

    #[DataProvider('provideInvalidRelations')]
    public function testCreatingABackupTaskWithAnInvalidRelationReturns422(string $field, bool $otherUser): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-tasks']);
        $data = self::taskData($user) + ['time_to_run_at' => '12:00'];
        $data[$field] = 'remote_server_id' === $field
            ? ($otherUser ? RemoteServerFactory::createOne()->getId() : 9999)
            : ($otherUser ? BackupDestinationFactory::createOne()->getId() : 9999);

        $client->jsonRequest('POST', '/api/backup-tasks', $data);

        self::assertResponseStatusCodeSame(422);
        $message = 'remote_server_id' === $field ? 'The selected remote server is invalid.' : 'The selected backup destination is invalid.';
        self::assertSame([$field => [$message]], self::json($client)['errors']);
    }

    public function testADatabaseTaskKeepsItsConnectionFields(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-tasks']);

        $client->jsonRequest('POST', '/api/backup-tasks', [
            'type' => 'database',
            'source_path' => null,
            'database_name' => 'shop',
            'database_type' => 'postgresql',
            'database_host' => 'db.internal',
            'database_port' => 5433,
            'time_to_run_at' => '12:00',
        ] + self::taskData($user));

        self::assertResponseStatusCodeSame(201);
        $data = self::json($client)['data'];
        self::assertSame(['type' => 'postgresql', 'host' => 'db.internal', 'port' => 5433], $data['database_connection']);
        self::assertSame('shop', $data['source']['database_name']);
    }

    public function testADatabaseHostWithShellCharactersIsRejected(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['create-backup-tasks']);

        $client->jsonRequest('POST', '/api/backup-tasks', [
            'type' => 'database',
            'database_name' => 'shop',
            'database_host' => 'db; rm -rf /',
            'database_port' => 70000,
            'time_to_run_at' => '12:00',
        ] + self::taskData($user));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['database_host', 'database_port'], array_keys(self::json($client)['errors']));
    }

    /**
     * Champs d'une tâche de fichiers, avec un serveur et une destination de l'utilisateur.
     *
     * @return array<string, mixed>
     */
    private static function taskData(User $user): array
    {
        return [
            'remote_server_id' => RemoteServerFactory::createOne(['user' => $user])->getId(),
            'backup_destination_id' => BackupDestinationFactory::createOne(['user' => $user])->getId(),
            'label' => 'Nightly files',
            'description' => 'Website files',
            'source_path' => '/var/www',
            'frequency' => 'daily',
            'maximum_backups_to_keep' => 5,
            'type' => 'files',
            'store_path' => '/blah/blah',
            'status' => 'ready',
            'user_id' => 1,
        ];
    }
}
