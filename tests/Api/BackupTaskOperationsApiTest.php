<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\BackupTask;
use App\Message\RunBackupTask;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Lancement, statut et prochaines exécutions d'une tâche : BackupRunTaskAPITest,
 * BackupTaskStatusAPITest et BackupTaskScheduledListTest de Laravel.
 */
final class BackupTaskOperationsApiTest extends WebTestCase
{
    use ApiTestTrait;
    use ClockSensitiveTrait;
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    public function testUserWithRunPermissionCanRunABackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['run-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(202);
        self::assertSame(['message' => 'Backup task initiated successfully.'], self::json($client));
        self::assertSame(BackupTask::STATUS_RUNNING, $task->getStatus());
        $messages = self::getQueuedMessages('backups');
        self::assertCount(1, $messages);
        self::assertEquals(new RunBackupTask((int) $task->getId()), $messages[0]->getMessage());
    }

    public function testAnAlreadyRunningTaskIsNotStartedAgain(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['run-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user, 'status' => BackupTask::STATUS_RUNNING]);

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'The backup task is already running.'], self::json($client));
        self::assertCount(0, self::getQueuedMessages('backups'));
    }

    public function testUserWithoutRunPermissionCannotRunABackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Access denied due to insufficient permissions. Required token ability scopes: run-backup-tasks'], self::json($client));
    }

    public function testUserCannotRunABackupTaskBelongingToAnotherUser(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['run-backup-tasks']);
        $task = BackupTaskFactory::createOne();

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Access denied. This backup task does not belong to you.'], self::json($client));
    }

    public function testUserCannotRunAPausedBackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['run-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user, 'pausedAt' => new \DateTimeImmutable()]);

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'The backup task is currently paused and cannot be executed.'], self::json($client));
    }

    public function testUserCannotRunABackupTaskWhenAnotherTaskIsRunningOnTheSameServer(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['run-backup-tasks']);
        $server = RemoteServerFactory::createOne(['user' => $user]);
        BackupTaskFactory::createOne(['user' => $user, 'remoteServer' => $server, 'status' => BackupTask::STATUS_RUNNING]);
        $task = BackupTaskFactory::createOne(['user' => $user, 'remoteServer' => $server]);

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['message' => 'Another task is currently running on the same remote server. Please try again later.'], self::json($client));
    }

    public function testRunningAMissingTaskReturns404(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['run-backup-tasks']);

        $client->request('POST', '/api/backup-tasks/9999/run');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['message' => 'Backup task not found'], self::json($client));
    }

    public function testRunningATaskRequiresAuthentication(): void
    {
        $client = self::apiClient();
        $task = BackupTaskFactory::createOne();

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['message' => 'Unauthenticated.'], self::json($client));
    }

    public function testRunningIsLimitedToFiveRequestsPerMinuteForEachUser(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['run-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        for ($i = 0; $i < 5; ++$i) {
            $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');
        }

        $client->request('POST', '/api/backup-tasks/'.$task->getId().'/run');

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['message' => 'Too many requests. Please try again later.'], self::json($client));

        $other = self::actingAs($client, abilities: ['run-backup-tasks']);
        $client->request('POST', '/api/backup-tasks/'.BackupTaskFactory::createOne(['user' => $other])->getId().'/run');
        self::assertResponseStatusCodeSame(202);
    }

    public function testUserCanViewTheStatusOfABackupTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/backup-tasks/'.$task->getId().'/status');

        self::assertResponseIsSuccessful();
        self::assertSame(['data' => ['id' => $task->getId(), 'status' => 'ready']], self::json($client));
    }

    public function testViewingTheStatusRequiresTheViewAbility(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['run-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/backup-tasks/'.$task->getId().'/status');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Access denied due to insufficient permissions. Required token ability scopes: view-backup-tasks'], self::json($client));
    }

    public function testTheStatusOfAMissingTaskReturns404(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-tasks']);

        $client->request('GET', '/api/backup-tasks/9999/status');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Not Found', 'message' => 'Backup task not found'], self::json($client));
    }

    public function testUserCannotViewTheStatusOfAnotherUsersTask(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne();

        $client->request('GET', '/api/backup-tasks/'.$task->getId().'/status');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => 'You are not authorized to view this backup task'], self::json($client));
    }

    public function testTheStatusIsLimitedToTwentyRequestsPerMinute(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        for ($i = 0; $i < 20; ++$i) {
            $client->request('GET', '/api/backup-tasks/'.$task->getId().'/status');
        }
        self::assertResponseHeaderSame('X-RateLimit-Remaining', '40');

        $client->request('GET', '/api/backup-tasks/'.$task->getId().'/status');

        self::assertResponseStatusCodeSame(429);
        self::assertSame(['message' => 'Too Many Attempts.'], self::json($client));
        self::assertResponseHasHeader('Retry-After');
    }

    public function testUserCanViewTheUpcomingRunsOfTheirTasks(): void
    {
        self::mockTime('2026-03-14 10:00:00');
        $client = self::apiClient();
        $user = self::actingAs($client, UserFactory::createOne(['timezone' => 'Europe/Paris', 'language' => 'fr']), ['view-backup-tasks']);
        $later = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Later', 'timeToRunAt' => '23:00']);
        $sooner = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Sooner', 'timeToRunAt' => '12:30', 'type' => 'database']);
        BackupTaskFactory::createOne(['user' => $user, 'pausedAt' => new \DateTimeImmutable()]);
        BackupTaskFactory::createOne(['timeToRunAt' => '11:00']);

        $client->request('GET', '/api/backup-tasks/upcoming');

        self::assertResponseIsSuccessful();
        self::assertSame(['data' => [
            ['backup_task_id' => $sooner->getId(), 'label' => 'Sooner', 'type' => 'Database', 'next_run' => '2026-03-14T13:30:00+01:00', 'next_run_human' => 'Samedi, 14 mars 2026 13:30'],
            ['backup_task_id' => $later->getId(), 'label' => 'Later', 'type' => 'Files', 'next_run' => '2026-03-15T00:00:00+01:00', 'next_run_human' => 'Dimanche, 15 mars 2026 00:00'],
        ]], self::json($client));
    }

    public function testTheUpcomingRunsRequireTheViewAbility(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['other-permission']);

        $client->request('GET', '/api/backup-tasks/upcoming');

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['message' => 'Access denied due to insufficient permissions. Required token ability scopes: view-backup-tasks'], self::json($client));
    }

    public function testTheUpcomingRunsAreEmptyWithoutTasks(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-tasks']);
        BackupTaskFactory::createOne();

        $client->request('GET', '/api/backup-tasks/upcoming');

        self::assertSame(['data' => []], self::json($client));
    }

    public function testLogsOfTheUsersTasksAreListedAndTheLatestOneCanBeRead(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        BackupTaskLogFactory::createOne(['backupTask' => $task]);
        $latest = BackupTaskLogFactory::createOne([
            'backupTask' => $task,
            'output' => 'Backup done',
            'finishedAt' => new \DateTimeImmutable('2026-03-14 10:05:00'),
            'successfulAt' => new \DateTimeImmutable('2026-03-14 10:05:00'),
        ]);
        BackupTaskLogFactory::createOne();

        $client->request('GET', '/api/backup-task-logs');
        self::assertResponseIsSuccessful();
        self::assertCount(2, self::json($client)['data']);

        $client->request('GET', '/api/backup-tasks/'.$task->getId().'/latest-log');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'id' => $latest->getId(),
            'backup_task_id' => $task->getId(),
            'output' => 'Backup done',
            'finished_at' => '2026-03-14 10:05:00',
            'status' => 'successful',
            'created_at' => $latest->getCreatedAt()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000000\Z'),
        ], self::json($client)['data']);
    }

    public function testTheLatestLogOfATaskWithoutLogsReturns404(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/backup-tasks/'.$task->getId().'/latest-log');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Not Found', 'message' => 'No logs found for this backup task.'], self::json($client));

        $client->request('GET', '/api/backup-tasks/9999/latest-log');
        self::assertSame(['error' => 'Not Found', 'message' => 'Backup task not found.'], self::json($client));
    }

    public function testUserCannotReadTheLogsOfAnotherUsersTask(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-tasks', 'delete-backup-tasks']);
        $log = BackupTaskLogFactory::createOne();

        $client->request('GET', '/api/backup-tasks/'.$log->getBackupTask()->getId().'/latest-log');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => 'You are not authorized to view this backup task.'], self::json($client));

        $client->request('GET', '/api/backup-task-logs/'.$log->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => 'You are not authorized to view this backup task log'], self::json($client));

        $client->request('DELETE', '/api/backup-task-logs/'.$log->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['error' => 'Forbidden', 'message' => 'You are not authorized to delete this backup task log'], self::json($client));
    }

    public function testUserCanDeleteALogOfTheirTask(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['delete-backup-tasks']);
        $log = BackupTaskLogFactory::createOne(['backupTask' => BackupTaskFactory::new(['user' => $user])]);
        $id = $log->getId();

        $client->request('DELETE', '/api/backup-task-logs/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertNull(BackupTaskLogFactory::repository()->find($id));

        $client->request('GET', '/api/backup-task-logs/'.$id);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAMissingLogReturns404(): void
    {
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-backup-tasks']);

        $client->request('GET', '/api/backup-task-logs/9999');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['error' => 'Not Found', 'message' => 'Backup task log not found'], self::json($client));
    }
}
