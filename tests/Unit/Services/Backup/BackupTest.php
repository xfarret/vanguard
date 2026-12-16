<?php

declare(strict_types=1);

use App\Exceptions\BackupTaskRuntimeException;
use App\Exceptions\BackupTaskZipException;
use App\Exceptions\DatabaseDumpException;
use App\Models\BackupDestination;
use App\Models\BackupTask;
use App\Models\BackupTaskLog;
use App\Models\RemoteServer;
use App\Services\Backup\BackupConstants;
use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\Contracts\BackupDestinationInterface;
use App\Services\Backup\Destinations\S3;
use Aws\S3\S3Client;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use phpseclib3\Crypt\Common\PrivateKey;
use Tests\Unit\Services\Backup\BackupTestClass;

beforeEach(function (): void {
    Event::fake();
    $this->backup = Mockery::mock(BackupTestClass::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();
    $this->mockSftp = Mockery::mock(SFTPInterface::class);
    $this->mockSftp->shouldReceive('setTimeout')->byDefault();
    $this->backup->shouldReceive('get_ssh_private_key')->andReturn('mock_private_key_content');
});

afterEach(function (): void {
    Mockery::close();
});

it('validates configuration successfully', function (): void {
    Config::set('app.ssh.passphrase', 'test_passphrase');
    Config::set('app.env', 'testing');

    $this->backup->shouldReceive('ssh_keys_exist')->andReturn(true);

    expect(fn () => $this->backup->publicValidateConfiguration())->not->toThrow(BackupTaskRuntimeException::class);
});

it('throws exception when SSH passphrase is not set', function (): void {
    Config::set('app.ssh.passphrase', null);
    Config::set('app.env', 'production');

    $this->backup->shouldReceive('ssh_keys_exist')->andReturn(true);

    expect(fn () => $this->backup->publicValidateConfiguration())->toThrow(BackupTaskRuntimeException::class);
});

it('obtains backup task', function (): void {
    $backupTask = BackupTask::factory()->create();

    $obtainedTask = $this->backup->obtainBackupTask($backupTask->id);

    expect($obtainedTask->id)->toBe($backupTask->id);
});

it('records backup task log', function (): void {
    $backupTask = BackupTask::factory()->create();
    $logOutput = 'Test log output';

    $backupTaskLog = $this->backup->recordBackupTaskLog($backupTask->id, $logOutput);

    expect($backupTaskLog)->toBeInstanceOf(BackupTaskLog::class)
        ->and($backupTaskLog->backup_task_id)->toBe($backupTask->id)
        ->and($backupTaskLog->output)->toBe($logOutput);
});

it('updates backup task log output', function (): void {
    $backupTaskLog = BackupTaskLog::factory()->create();
    $newLogOutput = 'Updated log output';

    $this->backup->updateBackupTaskLogOutput($backupTaskLog, $newLogOutput);

    expect($backupTaskLog->fresh()->output)->toBe($newLogOutput);
});

it('updates backup task status', function (): void {
    $backupTask = BackupTask::factory()->create(['status' => 'ready']);
    $newStatus = 'ready';

    $this->backup->updateBackupTaskStatus($backupTask, $newStatus);

    $backupTask->refresh();
    expect($backupTask->status)->toBe($newStatus);
});

it('checks if path exists', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source')->andReturn(['type' => 2]); // 2 for directory

    $result = $this->backup->checkPathExists($this->mockSftp, '/path/to/source');

    expect($result)->toBeTrue();
});

it('gets remote directory size', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('du --version')->andReturn('du (GNU coreutils) 8.32');
    $this->mockSftp->shouldReceive('exec')->with("du -sb '/path/to/source' | cut -f1")->andReturn('1024');

    $result = $this->backup->getRemoteDirectorySize($this->mockSftp, '/path/to/source');

    expect($result)->toBe(1024);
});

it('establishes SFTP connection', function (): void {
    // A real key pair in the isolated test storage (see Tests\TestCase): no alias
    // mock of PublicKeyLoader, which would replace the class for every later test.
    Config::set('app.ssh.passphrase', 'test_passphrase');
    test_create_keys();
    $remoteServer = RemoteServer::factory()->create([
        'ip_address' => '192.168.1.1',
        'port' => 22,
        'username' => 'testuser',
        'connectivity_status' => 'offline',
    ]);

    $backupTask = BackupTask::factory()->create([
        'remote_server_id' => $remoteServer->id,
    ]);

    $mockSftp = Mockery::mock(SFTPInterface::class);
    $mockSftp->shouldReceive('login')->with('testuser', Mockery::type(PrivateKey::class))->andReturn(true);

    $this->backup->shouldReceive('createSFTP')->andReturn($mockSftp);

    $sftp = $this->backup->establishSFTPConnection($backupTask);

    expect($sftp)->toBe($mockSftp)
        ->and($remoteServer->fresh()->connectivity_status)->toBe('online');
    test_restore_keys();
});

it('zips remote directory successfully', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('du --version')->andReturn('du (GNU coreutils) 8.32');
    $this->mockSftp->shouldReceive('exec')->with(Mockery::pattern('/^du -sb/'))->andReturn('1024');
    $this->mockSftp->shouldReceive('exec')->with("df -P '/tmp' | tail -1 | awk '{print $4}'")->andReturn('5000000');

    // Mock Laravel directory check (not a Laravel directory)
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/artisan')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/composer.json')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/package.json')->andReturn(false);

    // New approach uses a log file and filters zip output
    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/^cd '\/path\/to\/source' && zip -rX '\/tmp\/backup\.zip' \./"))
        ->andReturn('');

    // Test file existence and size check
    $this->mockSftp->shouldReceive('exec')
        ->with("test -f '/tmp/backup.zip' && stat -c%s '/tmp/backup.zip'")
        ->andReturn('512');

    // Cat the log file to check for errors
    $this->mockSftp->shouldReceive('exec')
        ->with("cat '/tmp/backup.zip.log' 2>/dev/null || echo \"\"")
        ->andReturn('');

    // Remove log file
    $this->mockSftp->shouldReceive('exec')
        ->with("rm -f '/tmp/backup.zip.log' 2>/dev/null")
        ->andReturn('');

    $this->backup->zipRemoteDirectory($this->mockSftp, '/path/to/source', '/tmp/backup.zip', []);

    expect(true)->toBeTrue();
});

it('throws exception when zipping fails due to zero file size', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('du --version')->andReturn('du (GNU coreutils) 8.32');
    $this->mockSftp->shouldReceive('exec')->with(Mockery::pattern('/^du -sb/'))->andReturn('1024');
    $this->mockSftp->shouldReceive('exec')->with("df -P '/tmp' | tail -1 | awk '{print $4}'")->andReturn('5000000');

    // Mock Laravel directory check (not a Laravel directory)
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/artisan')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/composer.json')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/package.json')->andReturn(false);

    // Mock the zip command execution
    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/^cd '\/path\/to\/source' && zip -rX '\/tmp\/backup\.zip' \./"))
        ->andReturn('');

    // Mock the log file contents check - no errors in log
    $this->mockSftp->shouldReceive('exec')
        ->with("cat '/tmp/backup.zip.log' 2>/dev/null || echo \"\"")
        ->andReturn('');

    // Mock the log file removal
    $this->mockSftp->shouldReceive('exec')
        ->with("rm -f '/tmp/backup.zip.log' 2>/dev/null")
        ->andReturn('');

    // Mock file check - file doesn't exist or is empty
    $this->mockSftp->shouldReceive('exec')
        ->with("test -f '/tmp/backup.zip' && stat -c%s '/tmp/backup.zip'")
        ->andReturn('');  // This should trigger the exception (non-numeric value)

    expect(fn () => $this->backup->zipRemoteDirectory($this->mockSftp, '/path/to/source', '/tmp/backup.zip', []))
        ->toThrow(BackupTaskZipException::class);
});

it('throws exception when zipping reports an error in log file', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('du --version')->andReturn('du (GNU coreutils) 8.32');
    $this->mockSftp->shouldReceive('exec')->with(Mockery::pattern('/^du -sb/'))->andReturn('1024');
    $this->mockSftp->shouldReceive('exec')->with("df -P '/tmp' | tail -1 | awk '{print $4}'")->andReturn('5000000');

    // Mock Laravel directory check (not a Laravel directory)
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/artisan')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/composer.json')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/package.json')->andReturn(false);

    // Mock the zip command execution
    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/^cd '\/path\/to\/source' && zip -rX '\/tmp\/backup\.zip' \./"))
        ->andReturn('');

    // Mock the log file containing errors
    $this->mockSftp->shouldReceive('exec')
        ->with("cat '/tmp/backup.zip.log' 2>/dev/null || echo \"\"")
        ->andReturn('error: could not create zip file');

    // Mock the log file removal
    $this->mockSftp->shouldReceive('exec')
        ->with("rm -f '/tmp/backup.zip.log' 2>/dev/null")
        ->andReturn('');

    // The command to retry with retryCommand should be mocked to ensure it works
    $this->backup->shouldReceive('retryCommand')
        ->once()
        ->andReturn('error: could not create zip file');

    expect(fn () => $this->backup->zipRemoteDirectory($this->mockSftp, '/path/to/source', '/tmp/backup.zip', []))
        ->toThrow(BackupTaskZipException::class, 'Failed to zip the directory after multiple attempts: error: could not create zip file');
});

it('throws exception when not enough disk space for zip', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('du --version')->andReturn('du (GNU coreutils) 8.32');
    $this->mockSftp->shouldReceive('exec')->with(Mockery::pattern('/^du -sb/'))->andReturn('5000000'); // 5MB source
    $this->mockSftp->shouldReceive('exec')->with("df -P '/tmp' | tail -1 | awk '{print $4}'")->andReturn('1000'); // Only 1MB available

    // Mock Laravel directory check (not a Laravel directory)
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/artisan')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/composer.json')->andReturn(false);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/package.json')->andReturn(false);

    expect(fn () => $this->backup->zipRemoteDirectory($this->mockSftp, '/path/to/source', '/tmp/backup.zip', []))
        ->toThrow(BackupTaskZipException::class, 'Not enough disk space to create the zip file.');
});

it('detects Laravel directory and applies standard exclusions', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('du --version')->andReturn('du (GNU coreutils) 8.32');
    $this->mockSftp->shouldReceive('exec')->with(Mockery::pattern('/^du -sb/'))->andReturn('1024');
    $this->mockSftp->shouldReceive('exec')->with("df -P '/tmp' | tail -1 | awk '{print $4}'")->andReturn('5000000');

    // Make it detect as Laravel directory
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/artisan')->andReturn(['type' => 1]);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/composer.json')->andReturn(['type' => 1]);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/source/package.json')->andReturn(['type' => 1]);

    // Check that it uses exclusions in the command
    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/^cd '\/path\/to\/source' && zip -rX '\/tmp\/backup\.zip' \. --exclude='node_modules\/\*'/"))
        ->andReturn('');

    // Cat the log file to check for errors
    $this->mockSftp->shouldReceive('exec')
        ->with("cat '/tmp/backup.zip.log' 2>/dev/null || echo \"\"")
        ->andReturn('');

    // Remove log file
    $this->mockSftp->shouldReceive('exec')
        ->with("rm -f '/tmp/backup.zip.log' 2>/dev/null")
        ->andReturn('');

    // Verify file exists and has non-zero size
    $this->mockSftp->shouldReceive('exec')
        ->with("test -f '/tmp/backup.zip' && stat -c%s '/tmp/backup.zip'")
        ->andReturn('512');

    $this->backup->zipRemoteDirectory($this->mockSftp, '/path/to/source', '/tmp/backup.zip', []);

    expect(true)->toBeTrue();
});

it('gets database type', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->with('mysql --version 2>&1')->andReturn('mysql  Ver 8.0.26');

    $dbType = $this->backup->getDatabaseType($this->mockSftp);

    expect($dbType)->toBe('mysql');
});

it('dumps remote database', function (): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/^\\(umask 077 && printf '%s\\\\n' '\\[client\\]' 'password=.*' > '\\/tmp\\/\\.my\\.cnf\\./"))
        ->andReturn('');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern('/^mysqldump --defaults-file=.*--opt --add-drop-table --skip-lock-tables --single-transaction/'))
        ->andReturn('');

    $this->mockSftp->shouldReceive('exec')
        ->with("cat '/path/to/dump.sql.error.log'")
        ->andReturn('');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern('/^head -n 20.*grep -E "CREATE|INSERT|DROP"/'))
        ->andReturn('1');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern('/^mv.*\.tmp.*\.sql/'))
        ->andReturn('');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/stat -c %s '\/path\/to\/dump\.sql' || echo \"0\"/"))
        ->andReturn('1024');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern('/^tail -n 10.*grep -q "Dump completed"/'))
        ->andReturn('1');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern('/^rm -f .*error\.log/'))
        ->andReturn('');

    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern('/^rm -f \/tmp\/\.my\.cnf\./'))
        ->andReturn('');

    $this->backup->dumpRemoteDatabase(
        $this->mockSftp,
        'mysql',
        '/path/to/dump.sql',
        'password',
        'testdb',
        null
    );

    expect(true)->toBeTrue();
});

it('checks if directory is a Laravel project', function (): void {
    $this->mockSftp->shouldReceive('stat')->with('/path/to/laravel/artisan')->andReturn(['type' => 1]);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/laravel/composer.json')->andReturn(['type' => 1]);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/laravel/package.json')->andReturn(['type' => 1]);

    $isLaravel = $this->backup->isLaravelDirectory($this->mockSftp, '/path/to/laravel');

    expect($isLaravel)->toBeTrue();
});

it('deletes folder', function (): void {
    $this->mockSftp->shouldReceive('exec')->with("rm -rf '/path/to/delete'")->andReturn('');

    $this->backup->deleteFolder($this->mockSftp, '/path/to/delete');

    expect(true)->toBeTrue();
});

it('creates backup destination instance', function (): void {
    $mock = Mockery::mock(BackupDestination::class);
    $mock->shouldReceive('getAttribute')->with('type')->andReturn('s3');
    $mock->shouldReceive('getAttribute')->with('s3_bucket_name')->andReturn('test-bucket');
    $mock->shouldReceive('getS3Client')->andReturn(Mockery::mock(S3Client::class));

    $s3Mock = Mockery::mock(S3::class, [Mockery::mock(S3Client::class), 'test-bucket']);
    $s3Mock->shouldReceive('listFiles')->andReturn([]);
    $s3Mock->shouldReceive('deleteFile')->andReturn(null);
    $s3Mock->shouldReceive('streamFiles')->andReturn(true);

    $instance = $this->backup->createBackupDestinationInstance($mock);

    expect($instance)->toBeInstanceOf(BackupDestinationInterface::class);
});

it('gets excluded directories for Laravel project', function (): void {
    // Simulate Laravel project detection
    $this->mockSftp->shouldReceive('stat')->with('/path/to/laravel/artisan')->andReturn(['type' => 1]);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/laravel/composer.json')->andReturn(['type' => 1]);
    $this->mockSftp->shouldReceive('stat')->with('/path/to/laravel/package.json')->andReturn(['type' => 1]);

    // Mock finding symlinks
    $this->mockSftp->shouldReceive('exec')
        ->with(Mockery::pattern("/find '\/path\/to\/laravel' -type l -printf/"))
        ->andReturn("public/storage\nsome/other/link");

    $excludedDirs = $this->backup->getExcludedDirectories($this->mockSftp, '/path/to/laravel');

    // Should contain both Laravel standard exclusions and the symlinks
    expect($excludedDirs)->toContain('node_modules/*')
        ->toContain('vendor/*')
        ->toContain('public/storage')
        ->toContain('some/other/link');
});

/**
 * Mock the SFTP commands of a successful dump and return the list of the
 * commands that were run.
 *
 * @return ArrayObject<int, string>
 */
function recordDumpCommands(MockInterface $sftp): ArrayObject
{
    $commands = new ArrayObject;

    $sftp->shouldReceive('isConnected')->andReturn(true);
    $sftp->shouldReceive('exec')->andReturnUsing(function (string $command) use ($commands): string {
        $commands[] = $command;

        return match (true) {
            str_starts_with($command, 'head -'), str_starts_with($command, 'tail -n 10') => '1',
            str_starts_with($command, 'stat -c') => '1024',
            default => '',
        };
    });

    return $commands;
}

it('dumps a MySQL database as the given database user', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'mysql', '/path/to/dump.sql', 'secret', 'testdb', null, 'backup_user');

    expect($commands[0])->toStartWith("(umask 077 && printf '%s\\n' '[client]' 'user=\"backup_user\"' 'password=\"secret\"' > '/tmp/.my.cnf.")
        ->and(collect($commands)->first(fn (string $command): bool => str_starts_with($command, 'mysqldump')))->not->toContain('-u');
});

it('dumps a MySQL database as the SSH user when no database user is set', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'mysql', '/path/to/dump.sql', 'secret', 'testdb', null);

    expect($commands[0])->toStartWith("(umask 077 && printf '%s\\n' '[client]' 'password=\"secret\"' > '/tmp/.my.cnf.");
});

it('dumps a PostgreSQL database as the given database user over TCP', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.sql', 'secret', 'testdb', null, 'backup_user');

    expect($commands[0])->toStartWith("PGPASSWORD='secret' pg_dump -h localhost -U 'backup_user' -Fc -b  'testdb' > ");
});

it('dumps a PostgreSQL database as the SSH user when no database user is set', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.sql', 'secret', 'testdb', null);

    expect($commands[0])->toStartWith("PGPASSWORD='secret' pg_dump -Fc -b  'testdb' > ");
});

it('dumps a MySQL database on another host and port', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'mysql', '/path/to/dump.sql', 'secret', 'testdb', null, 'backup_user', 'db.internal', 3307);

    expect($commands[0])->toStartWith("(umask 077 && printf '%s\\n' '[client]' 'user=\"backup_user\"' 'host=\"db.internal\"' 'port=3307' 'password=\"secret\"' > '/tmp/.my.cnf.");
});

it('dumps a local MySQL database on another port over TCP', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'mysql', '/path/to/dump.sql', 'secret', 'testdb', null, null, null, 3307);

    expect($commands[0])->toStartWith("(umask 077 && printf '%s\\n' '[client]' 'host=\"127.0.0.1\"' 'port=3307' 'password=\"secret\"' > '/tmp/.my.cnf.");
});

it('dumps a PostgreSQL database on another host and port', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.sql', 'secret', 'testdb', null, 'backup_user', '172.17.0.1', 5444);

    expect($commands[0])->toStartWith("PGPASSWORD='secret' pg_dump -h '172.17.0.1' -p 5444 -U 'backup_user' -Fc -b  'testdb' > ");
});

it('dumps a local PostgreSQL database on another port through the socket', function (): void {
    $commands = recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.sql', 'secret', 'testdb', null, null, null, 5433);

    expect($commands[0])->toStartWith("PGPASSWORD='secret' pg_dump -p 5433 -Fc -b  'testdb' > ");
});

it('measures a database on another host and port', function (string $type, string $expected): void {
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->once()->with(Mockery::on(fn (string $command): bool => str_contains($command, $expected)))->andReturn('2048');

    expect($this->backup->getRemoteDatabaseSize($this->mockSftp, $type, 'testdb', 'secret', 'backup_user', 'db.internal', 6000))->toBe(2048);
})->with([
    'mysql' => ['mysql', "mysql -h 'db.internal' -P 6000 -u 'backup_user' -p'secret'"],
    'postgresql' => ['postgresql', "psql -h 'db.internal' -p 6000 -U 'backup_user' -d 'testdb'"],
]);

it('runs the dump without the SSH timeout, then restores it', function (): void {
    $timeouts = [];
    $this->mockSftp->shouldReceive('setTimeout')->andReturnUsing(function (int $timeout) use (&$timeouts): void {
        $timeouts[] = $timeout;
    });
    recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.sql', 'secret', 'testdb', null, 'backup_user');

    expect($timeouts)->toBe([0, BackupConstants::SSH_COMMAND_TIMEOUT]);
});

it('does not log the database password with the dump command', function (): void {
    Log::spy();
    recordDumpCommands($this->mockSftp);

    $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.sql', 'S3cret-pass', 'testdb', null, 'backup_user');

    Log::shouldHaveReceived('debug')->withArgs(fn (string $message, array $context = []): bool => $message === 'Database dump command.'
        && str_contains((string) $context['command'], "PGPASSWORD='********'")
        && ! str_contains((string) $context['command'], 'S3cret-pass'));
});

it('verifies a PostgreSQL dump by its custom format signature', function (string $verifyResult, bool $valid): void {
    $commands = new ArrayObject;
    $this->mockSftp->shouldReceive('isConnected')->andReturn(true);
    $this->mockSftp->shouldReceive('exec')->andReturnUsing(function (string $command) use ($commands, $verifyResult): string {
        $commands[] = $command;

        return match (true) {
            str_starts_with($command, 'head -c 5') => $verifyResult,
            str_starts_with($command, 'stat -c') => '1024',
            default => '',
        };
    });

    if (! $valid) {
        $this->expectException(DatabaseDumpException::class);
    }

    try {
        $this->backup->dumpRemoteDatabase($this->mockSftp, 'postgresql', '/path/to/dump.dump', 'secret', 'testdb', null);
    } finally {
        expect(collect($commands)->contains("head -c 5 '/path/to/dump.dump.tmp' | grep -q \"PGDMP\" && echo \"1\" || echo \"0\""))->toBeTrue();
    }
})->with([
    'custom format archive' => ['1', true],
    'anything else' => ['0', false],
]);

it('names dump files after the database type', function (): void {
    expect($this->backup->dumpFileExtension('postgresql'))->toBe('dump')
        ->and($this->backup->dumpFileExtension('mysql'))->toBe('sql');
});
