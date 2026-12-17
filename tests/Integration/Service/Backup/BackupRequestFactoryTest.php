<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Backup;

use App\Service\Backup\BackupRequestFactory;
use App\BackupEngine\Model\BackupRequest;
use App\BackupEngine\Model\DatabaseSettings;
use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\Script;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\ScriptFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Tests Laravel : DatabaseConnectionFieldsTest (type, hôte et port de la base).
 */
final class BackupRequestFactoryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testItDescribesAFilesBackup(): void
    {
        $task = BackupTaskFactory::createOne([
            'user' => UserFactory::new(['timezone' => 'Europe/Paris']),
            'remoteServer' => RemoteServerFactory::new(['ipAddress' => '203.0.113.5', 'port' => '2200', 'username' => 'deploy']),
            'backupDestination' => BackupDestinationFactory::new(['type' => BackupDestination::TYPE_CUSTOM_S3, 'label' => 'Garage', 'customS3Endpoint' => 'http://garage:3900', 'pathStyleEndpoint' => true]),
            'sourcePath' => '/var/www',
            'storePath' => 'site',
            'appendedFileName' => 'nightly',
            'maximumBackupsToKeep' => 5,
            'encryptionPassword' => 'secret',
        ]);
        $task->addScript(ScriptFactory::createOne(['type' => Script::TYPE_PRESCRIPT, 'script' => 'echo pre']));
        $task->addScript(ScriptFactory::createOne(['type' => Script::TYPE_POSTSCRIPT, 'script' => 'echo post']));

        $request = new BackupRequestFactory()->create($task);

        self::assertSame(BackupRequest::TYPE_FILES, $request->type);
        self::assertSame(['203.0.113.5', 2200, 'deploy'], [$request->server->host, $request->server->port, $request->server->username]);
        self::assertSame('http://garage:3900', $request->destination->s3Endpoint);
        self::assertTrue($request->destination->s3PathStyleEndpoint);
        self::assertSame(['/var/www', 'site', 'nightly', 5, 'secret', 'Europe/Paris'], [$request->sourcePath, $request->storePath, $request->appendedFileName, $request->maximumBackupsToKeep, $request->encryptionPassword, $request->timezone]);
        self::assertNull($request->database);
        self::assertSame(['echo pre'], array_map(static fn (\App\BackupEngine\Model\ScriptSettings $script): string => $script->script, $request->preBackupScripts));
        self::assertSame(['echo post'], array_map(static fn (\App\BackupEngine\Model\ScriptSettings $script): string => $script->script, $request->postBackupScripts));
    }

    public function testItDescribesADatabaseBackup(): void
    {
        $task = BackupTaskFactory::createOne([
            'remoteServer' => RemoteServerFactory::new(['databaseUsername' => 'app', 'databasePassword' => 'db-secret']),
            'type' => BackupTask::TYPE_DATABASE,
            'databaseName' => 'shop',
            'databaseType' => 'postgresql',
            'databaseHost' => ' db.internal ',
            'databasePort' => 5444,
            'excludedDatabaseTables' => 'sessions, cache',
        ]);

        $database = new BackupRequestFactory()->create($task)->database;

        self::assertEquals(new DatabaseSettings('shop', 'db-secret', 'app', 'postgresql', 'db.internal', 5444, ['sessions', 'cache']), $database);
    }

    public function testADatabaseWithoutTypeHostOrPortKeepsTheDetection(): void
    {
        $task = BackupTaskFactory::createOne(['type' => BackupTask::TYPE_DATABASE, 'databaseName' => 'shop', 'databaseType' => '', 'databaseHost' => '  ']);

        $database = new BackupRequestFactory()->create($task)->database;

        self::assertNotNull($database);
        self::assertNull($database->type);
        self::assertNull($database->host);
        self::assertNull($database->port);
        self::assertSame([], $database->excludedTables);
    }
}
