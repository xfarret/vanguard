<?php

declare(strict_types=1);

namespace App\Tests\Integration\LaravelImport;

use App\Entity\BackupTask;
use App\Security\Encryption\LaravelEncrypter;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class ImportFromLaravelCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testImportIsReplayable(): void
    {
        $server = RemoteServerFactory::createOne();
        $task = BackupTaskFactory::createOne();
        $connection = self::getContainer()->get(Connection::class);
        // État laissé par Laravel : mot de passe de base en clair, tâche sans jeton,
        // audit contenant un haché de mot de passe et une clé S3 chiffrée.
        $connection->update('remote_servers', ['database_password' => 'en-clair'], ['id' => $server->getId()]);
        $connection->update('backup_tasks', ['webhook_token' => null], ['id' => $task->getId()]);
        $connection->insert('audit_logs', [
            'message' => 'User Updated',
            'context' => '{"old":{"password":"$2y$12$ancien","name":"A"},"new":{"password":"$2y$12$nouveau","name":"B"},"class":"App\\\\Models\\\\User","id":1}',
            'created_at' => '2026-01-01 00:00:00',
        ]);
        $auditId = (int) $connection->lastInsertId();

        self::assertSame(Command::SUCCESS, $this->runImport());

        $password = (string) $connection->fetchOne('SELECT database_password FROM remote_servers WHERE id = ?', [$server->getId()]);
        self::assertSame('en-clair', self::getContainer()->get(LaravelEncrypter::class)->decryptString($password));
        $token = (string) $connection->fetchOne('SELECT webhook_token FROM backup_tasks WHERE id = ?', [$task->getId()]);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);
        self::assertSame(
            ['old' => ['password' => '[encrypted]', 'name' => 'A'], 'new' => ['password' => '[encrypted]', 'name' => 'B'], 'class' => 'App\Models\User', 'id' => 1],
            json_decode((string) $connection->fetchOne('SELECT context FROM audit_logs WHERE id = ?', [$auditId]), true),
        );

        // Deuxième passage : rien ne change.
        self::assertSame(Command::SUCCESS, $this->runImport());
        self::assertSame($password, $connection->fetchOne('SELECT database_password FROM remote_servers WHERE id = ?', [$server->getId()]));
        self::assertSame($token, $connection->fetchOne('SELECT webhook_token FROM backup_tasks WHERE id = ?', [$task->getId()]));
    }

    public function testWeeklyTasksGetTheDayOfTheirLastRun(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $scheduled = BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY]);
        $ran = BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY]);
        $daily = BackupTaskFactory::createOne();
        // État laissé par Laravel : pas de jour. 2026-12-14 est un lundi, 2026-12-17 un jeudi.
        $connection->executeStatement('UPDATE backup_tasks SET weekly_day = NULL');
        $connection->update('backup_tasks', ['last_scheduled_weekly_run_at' => '2026-12-14 02:30:00', 'last_run_at' => '2026-12-17 02:30:00'], ['id' => $scheduled->getId()]);
        $connection->update('backup_tasks', ['last_run_at' => '2026-12-17 02:30:00'], ['id' => $ran->getId()]);

        self::assertSame(Command::SUCCESS, $this->runImport());

        $day = static fn (?int $id): mixed => $connection->fetchOne('SELECT weekly_day FROM backup_tasks WHERE id = ?', [$id]);
        self::assertSame(1, $day($scheduled->getId()));
        self::assertSame(4, $day($ran->getId()));
        self::assertNull($day($daily->getId()));
    }

    public function testASecretEncryptedWithAnotherKeyFailsTheImport(): void
    {
        $server = RemoteServerFactory::createOne();
        $other = new LaravelEncrypter('base64:'.base64_encode(str_repeat('x', 32)));
        self::getContainer()->get(Connection::class)->update('remote_servers', ['database_password' => $other->encryptString('secret')], ['id' => $server->getId()]);

        self::assertSame(Command::FAILURE, $this->runImport());
    }

    private function runImport(): int
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:import-from-laravel'));

        return $tester->execute([]);
    }
}
