<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine;

use App\BackupEngine\BackupEngine;
use App\BackupEngine\EngineSettings;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Model\BackupRequest;
use App\BackupEngine\Model\DatabaseSettings;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ScriptSettings;
use App\BackupEngine\Model\ServerSettings;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Tests\Unit\BackupEngine\Fake\FakeDestination;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use App\Tests\Unit\BackupEngine\Fake\RecordingObserver;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Déroulé des sauvegardes de FileBackupTask et DatabaseBackupTask (tests Laravel
 * FileBackupTaskTest, DatabaseBackupTaskTest et AbstractBackupTaskTest).
 */
final class BackupEngineTest extends TestCase
{
    private const string FILE_NAME = 'backup_42_20261216102030.zip';
    private const string TIME = '[16-12-2026 11:20:30] ';

    private FakeSftpClient $sftp;

    private FakeDestination $destination;

    private RecordingObserver $observer;

    private ?\Throwable $connectionError = null;

    /** @var list<array{string, int, string}> */
    private array $connections = [];

    protected function setUp(): void
    {
        $this->sftp = new FakeSftpClient();
        $this->sftp->directories[] = '/srv/site';
        $this->sftp
            ->on('/^du --version/', 'du (GNU coreutils) 9.1')
            ->on('/^du -sb/', "1048576\n")
            ->on('/^df -P/', "1000000\n")
            ->on('/^test -f/', "2048\n")
            ->on('/^stat -c/', "2048\n")
            ->on('/^head -/', '1')
            ->on('/^command -v openssl/', '/usr/bin/openssl');
        $this->sftp->files['/tmp/'.self::FILE_NAME] = 'zip';
        $this->destination = new FakeDestination();
        $this->observer = new RecordingObserver();
    }

    public function testItBacksUpADirectory(): void
    {
        $result = $this->engine()->run($this->filesRequest(), $this->observer);

        self::assertTrue($result->successful, (string) $result->error?->getMessage());
        self::assertSame(self::FILE_NAME, $result->fileName);
        self::assertSame(2048, $result->size);
        self::assertSame($this->log(
            'Backup task initiated.',
            'Attempting to connect to remote server.',
            'Secure SSH connection established with the remote server.',
            "Source directory '/srv/site' size: 1.0 MB.",
            'Directory compression complete. Archive location: /tmp/'.self::FILE_NAME.'.',
            'File backup has been uploaded to Garage - Custom S3: '.self::FILE_NAME,
            'Temporary server file removed after successful backup operation.',
            'Backup task has been completed.',
        ), $result->output);
        self::assertSame([['127.0.0.1', 2223, 'vanguard']], $this->connections);
        self::assertSame([['remotePath' => '/tmp/'.self::FILE_NAME, 'fileName' => self::FILE_NAME, 'storagePath' => 'backups/site']], $this->destination->uploads);
        self::assertArrayNotHasKey('/tmp/'.self::FILE_NAME, $this->sftp->files);
        self::assertSame(1, $this->observer->reachable);
        // Le journal est signalé à chaque ligne, pour la diffusion en direct.
        self::assertCount(8, $this->observer->outputs);
        self::assertSame(self::TIME."Backup task initiated.\n", $this->observer->outputs[0]);
        self::assertSame($result->output, end($this->observer->outputs));
        self::assertGreaterThan(0, $this->observer->progress);
        self::assertSame([], $this->destination->patterns);
    }

    public function testItPrefixesTheFileName(): void
    {
        $engine = $this->engine();

        self::assertSame('nightly_backup_42_20261216102030.dump', $engine->backupFileName($this->filesRequest(appendedFileName: 'nightly'), 'dump'));
        self::assertSame(self::FILE_NAME, $engine->backupFileName($this->filesRequest(), 'zip'));
    }

    public function testItFailsWhenThePathDoesNotExist(): void
    {
        $result = $this->engine()->run($this->filesRequest(sourcePath: '/missing'), $this->observer);

        self::assertFalse($result->successful);
        self::assertNull($result->fileName);
        self::assertStringEndsWith("Error in backup process: The path specified does not exist.\n", $result->output);
        self::assertSame([], $this->destination->uploads);
    }

    public function testItFailsWhenTheDirectoryIsTooLarge(): void
    {
        $result = $this->engine(new EngineSettings(fileSizeLimit: 1024, retryDelaySeconds: 0))->run($this->filesRequest(), $this->observer);

        self::assertFalse($result->successful);
        self::assertStringEndsWith("Error in backup process: Directory size exceeds the limit.\n", $result->output);
    }

    public function testItExcludesTheLaravelFolders(): void
    {
        foreach (['artisan', 'composer.json', 'package.json'] as $file) {
            $this->sftp->files['/srv/site/'.$file] = '';
        }

        $result = $this->engine()->run($this->filesRequest(), $this->observer);

        self::assertStringContainsString('Laravel project detected. Standard Laravel folder exclusions will be applied.', $result->output);
        $zip = (string) current(preg_grep('/zip -rX/', $this->sftp->commands) ?: ['']);
        self::assertStringContainsString("--exclude='node_modules/*' --exclude='vendor/*'", $zip);
    }

    public function testItFailsWhenTheUploadFails(): void
    {
        $this->destination->uploadSucceeds = false;

        $result = $this->engine()->run($this->filesRequest(), $this->observer);

        self::assertStringEndsWith("Error in backup process: Failed to upload the zip file to destination.\n", $result->output);
    }

    public function testItKeepsTheNewestBackups(): void
    {
        $this->destination->files = ['backup_42_4.zip', 'backup_42_3.zip', 'backup_42_2.zip', 'backup_42_1.zip'];

        $result = $this->engine()->run($this->filesRequest(maximumBackupsToKeep: 2), $this->observer);

        self::assertSame(['*backup_42_*.zip'], $this->destination->patterns);
        self::assertSame(['backup_42_1.zip', 'backup_42_2.zip'], $this->destination->deleted);
        self::assertStringContainsString("Initiating backup rotation. Retention limit: 2 backups.\n".self::TIME.'File backup has been uploaded', $result->output);
    }

    public function testItDoesNotRotateOnTheLocalDestination(): void
    {
        $this->destination->files = ['backup_42_2.zip', 'backup_42_1.zip'];

        $this->engine()->run($this->filesRequest(maximumBackupsToKeep: 1, destination: new DestinationSettings(DestinationSettings::TYPE_LOCAL, 'Disque')), $this->observer);

        self::assertSame([], $this->destination->deleted);
    }

    public function testItEncryptsTheArchive(): void
    {
        $result = $this->engine()->run($this->filesRequest(encryptionPassword: 'chut'), $this->observer);

        self::assertTrue($result->successful);
        self::assertStringContainsString(self::TIME."Encrypting backup file.\n".self::TIME."Backup file encrypted successfully.\n", $result->output);
        self::assertNotEmpty(preg_grep("/^openssl enc -aes-256-cbc -in '\\/tmp\\/backup_42_[^']*' -out .* -pass pass:'chut' -pbkdf2 -iter 100000 -nosalt && /", $this->sftp->commands));
    }

    public function testItRunsTheScriptsAroundTheBackup(): void
    {
        $this->sftp->on('/^\/tmp\/script_/', "done\n");
        $request = $this->filesRequest(
            preBackupScripts: [new ScriptSettings('pre', 'Avant', 'echo done')],
            postBackupScripts: [new ScriptSettings('post', 'Après', 'echo done')],
        );

        $result = $this->engine()->run($request, $this->observer);

        self::assertStringContainsString("Pre-backup script output: done\n\n".self::TIME."Pre-backup script found for this backup task.\n", $result->output);
        self::assertStringContainsString(self::TIME."Post-backup script found for this backup task.\n".self::TIME.'Backup task has been completed.', $result->output);
        self::assertSame([['id' => 'pre', 'output' => "done\n", 'successful' => true], ['id' => 'post', 'output' => "done\n", 'successful' => true]], $this->observer->scripts);
    }

    public function testItStopsWhenAPreBackupScriptFails(): void
    {
        $this->sftp->failPut = true;
        $this->sftp->lastError = 'disk full';

        $result = $this->engine()->run($this->filesRequest(preBackupScripts: [new ScriptSettings('pre', 'Avant', 'true')]), $this->observer);

        self::assertFalse($result->successful);
        self::assertStringContainsString('Pre-backup script failed: Script execution failed: Unable to upload the script: disk full', $result->output);
        self::assertStringEndsWith("Error in backup process: Pre-backup script execution failed: Script execution failed: Unable to upload the script: disk full\n", $result->output);
        self::assertFalse($this->observer->scripts[0]['successful']);
        self::assertSame([], $this->destination->uploads);
    }

    public function testItReportsAConnectionFailure(): void
    {
        $this->connectionError = new SshConnectionException('SSH Login failed: denied');

        $result = $this->engine()->run($this->filesRequest(), $this->observer);

        self::assertFalse($result->successful);
        self::assertSame(0, $this->observer->reachable);
        self::assertSame($this->log('Backup task initiated.', 'Attempting to connect to remote server.')."Error in backup process: SSH Login failed: denied\n", $result->output);
        self::assertInstanceOf(SshConnectionException::class, $result->error);
    }

    public function testItBacksUpADatabase(): void
    {
        $this->sftp->files['/tmp/backup_42_20261216102030.dump'] = 'PGDMP';
        $this->destination->files = ['backup_42_3.dump', 'backup_42_2.sql', 'backup_42_1.sql'];

        $result = $this->engine()->run($this->databaseRequest(new DatabaseSettings('shop', 'secret', 'app', DatabaseSettings::TYPE_POSTGRESQL, excludedTables: ['sessions'])), $this->observer);

        self::assertTrue($result->successful, (string) $result->error?->getMessage());
        self::assertSame('backup_42_20261216102030.dump', $result->fileName);
        self::assertSame($this->log(
            'Backup task initiated.',
            'Attempting to connect to remote server.',
            'Secure SSH connection established with the remote server.',
            'Configured database type: Postgresql.',
            'Initiating backup rotation. Retention limit: 2 backups.',
            'Database backup has been uploaded to Garage - Custom S3: backup_42_20261216102030.dump',
            'Temporary server file removed after successful backup operation.',
            'Backup task has been completed.',
        ), $result->output);
        self::assertNotEmpty(preg_grep("/^PGPASSWORD='secret' pg_dump -h localhost -U 'app' -Fc -b  -T 'sessions' 'shop' > '\\/tmp\\/backup_42_20261216102030.dump.tmp'/", $this->sftp->commands));
        self::assertSame(['*backup_42_*'], $this->destination->patterns);
        self::assertSame(['backup_42_1.sql'], $this->destination->deleted);
    }

    public function testItDetectsTheDatabaseTypeAndLogsTheHost(): void
    {
        $this->sftp->on('/^mysql --version/', 'mysql  Ver 15.1 Distrib 10.11.6-MariaDB')->on('/^tail -n 10/', '1');
        $this->sftp->files['/tmp/backup_42_20261216102030.sql'] = 'CREATE TABLE';

        $result = $this->engine()->run($this->databaseRequest(new DatabaseSettings('shop', 'secret', host: 'mariadb', port: 3306)), $this->observer);

        self::assertTrue($result->successful, (string) $result->error?->getMessage());
        self::assertStringContainsString(self::TIME."Detected database type: Mysql.\n".self::TIME."Connecting to the database at mariadb:3306.\n", $result->output);
        self::assertSame('backup_42_20261216102030.sql', $result->fileName);
    }

    public function testItNeedsADatabasePassword(): void
    {
        $result = $this->engine()->run($this->databaseRequest(new DatabaseSettings('shop', '')), $this->observer);

        self::assertStringEndsWith("Error in backup process: Please provide a database password for the remote server.\n", $result->output);
        self::assertSame([], $this->connections);
    }

    private function engine(?EngineSettings $settings = null): BackupEngine
    {
        $settings ??= new EngineSettings(retryDelaySeconds: 0);
        $connector = new readonly class ($this) implements SshConnector {
            public function __construct(private BackupEngineTest $test)
            {
            }

            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                return $this->test->connect($host, $port, $username);
            }
        };

        return new BackupEngine($connector, $this->destination, new RemoteCommands(new NullLogger(), $settings), new MockClock('2026-12-16 10:20:30', 'UTC'), new NullLogger(), $settings);
    }

    /**
     * @internal appelée par le faux connecteur
     */
    public function connect(string $host, int $port, string $username): SftpClient
    {
        if ($this->connectionError instanceof \Throwable) {
            throw $this->connectionError;
        }
        $this->connections[] = [$host, $port, $username];

        return $this->sftp;
    }

    /**
     * @param list<ScriptSettings> $preBackupScripts
     * @param list<ScriptSettings> $postBackupScripts
     */
    private function filesRequest(
        string $sourcePath = '/srv/site',
        ?string $appendedFileName = null,
        int $maximumBackupsToKeep = 0,
        ?string $encryptionPassword = null,
        ?DestinationSettings $destination = null,
        array $preBackupScripts = [],
        array $postBackupScripts = [],
    ): BackupRequest {
        return new BackupRequest(
            taskId: 42,
            type: BackupRequest::TYPE_FILES,
            server: new ServerSettings('127.0.0.1', 2223, 'vanguard'),
            destination: $destination ?? new DestinationSettings(DestinationSettings::TYPE_CUSTOM_S3, 'Garage'),
            sourcePath: $sourcePath,
            storePath: 'backups/site',
            encryptionPassword: $encryptionPassword,
            appendedFileName: $appendedFileName,
            maximumBackupsToKeep: $maximumBackupsToKeep,
            timezone: 'Europe/Paris',
            preBackupScripts: $preBackupScripts,
            postBackupScripts: $postBackupScripts,
        );
    }

    private function databaseRequest(DatabaseSettings $database): BackupRequest
    {
        return new BackupRequest(
            taskId: 42,
            type: BackupRequest::TYPE_DATABASE,
            server: new ServerSettings('127.0.0.1', 2223, 'vanguard'),
            destination: new DestinationSettings(DestinationSettings::TYPE_CUSTOM_S3, 'Garage'),
            database: $database,
            maximumBackupsToKeep: 2,
            timezone: 'Europe/Paris',
        );
    }

    private function log(string ...$messages): string
    {
        return implode('', array_map(static fn (string $message): string => self::TIME.$message."\n", $messages));
    }
}
