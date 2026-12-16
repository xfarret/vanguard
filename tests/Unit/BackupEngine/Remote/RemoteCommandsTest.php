<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Remote;

use App\BackupEngine\EngineSettings;
use App\BackupEngine\Exception\ArchiveException;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Exception\DatabaseDumpException;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Model\DatabaseSettings;
use App\BackupEngine\Model\ScriptSettings;
use App\BackupEngine\Remote\RemoteCommands;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

/**
 * Les commandes attendues sont celles des tests Laravel (tests/Unit/Services/Backup/BackupTest.php
 * et AbstractBackupTaskTest.php) : le moteur doit lancer les mêmes.
 */
final class RemoteCommandsTest extends TestCase
{
    private FakeSftpClient $sftp;

    private RemoteCommands $commands;

    protected function setUp(): void
    {
        $this->sftp = new FakeSftpClient();
        $this->commands = new RemoteCommands(new NullLogger(), new EngineSettings(retryDelaySeconds: 0));
    }

    /**
     * @return iterable<string, array{DatabaseSettings, non-empty-string}>
     */
    public static function mysqlOptionFiles(): iterable
    {
        yield 'utilisateur de la base' => [new DatabaseSettings('testdb', 'secret', 'backup_user'), "(umask 077 && printf '%s\\n' '[client]' 'user=\"backup_user\"' 'password=\"secret\"' > '/tmp/.my.cnf."];
        yield 'utilisateur SSH' => [new DatabaseSettings('testdb', 'secret'), "(umask 077 && printf '%s\\n' '[client]' 'password=\"secret\"' > '/tmp/.my.cnf."];
        yield 'autre hôte et port' => [new DatabaseSettings('testdb', 'secret', 'backup_user', host: 'db.internal', port: 3307), "(umask 077 && printf '%s\\n' '[client]' 'user=\"backup_user\"' 'host=\"db.internal\"' 'port=3307' 'password=\"secret\"' > '/tmp/.my.cnf."];
        yield 'port local en TCP' => [new DatabaseSettings('testdb', 'secret', port: 3307), "(umask 077 && printf '%s\\n' '[client]' 'host=\"127.0.0.1\"' 'port=3307' 'password=\"secret\"' > '/tmp/.my.cnf."];
    }

    /**
     * @param non-empty-string $expected
     */
    #[DataProvider('mysqlOptionFiles')]
    public function testItWritesTheMysqlCredentialsInAnOptionFile(DatabaseSettings $database, string $expected): void
    {
        $this->recordSuccessfulDump();

        $this->commands->dumpDatabase($this->sftp, $database, DatabaseSettings::TYPE_MYSQL, '/path/to/dump.sql');

        self::assertStringStartsWith($expected, $this->sftp->commands[0]);
        $dump = $this->firstCommandStartingWith('mysqldump');
        self::assertStringNotContainsString('-u', $dump);
        self::assertStringNotContainsString('secret', $dump);
        self::assertNotEmpty(preg_grep("/^rm -f '\\/tmp\\/\\.my\\.cnf\\./", $this->sftp->commands));
    }

    /**
     * @return iterable<string, array{DatabaseSettings, non-empty-string}>
     */
    public static function postgresDumps(): iterable
    {
        yield 'utilisateur de la base, en TCP' => [new DatabaseSettings('testdb', 'secret', 'backup_user'), "PGPASSWORD='secret' pg_dump -h localhost -U 'backup_user' -Fc -b  'testdb' > "];
        yield 'utilisateur SSH' => [new DatabaseSettings('testdb', 'secret'), "PGPASSWORD='secret' pg_dump -Fc -b  'testdb' > "];
        yield 'autre hôte et port' => [new DatabaseSettings('testdb', 'secret', 'backup_user', host: '172.17.0.1', port: 5444), "PGPASSWORD='secret' pg_dump -h '172.17.0.1' -p 5444 -U 'backup_user' -Fc -b  'testdb' > "];
        yield 'port local par le socket' => [new DatabaseSettings('testdb', 'secret', port: 5433), "PGPASSWORD='secret' pg_dump -p 5433 -Fc -b  'testdb' > "];
    }

    /**
     * @param non-empty-string $expected
     */
    #[DataProvider('postgresDumps')]
    public function testItDumpsPostgresqlInTheCustomFormat(DatabaseSettings $database, string $expected): void
    {
        $this->recordSuccessfulDump();

        $this->commands->dumpDatabase($this->sftp, $database, DatabaseSettings::TYPE_POSTGRESQL, '/path/to/dump.dump');

        self::assertStringStartsWith($expected, $this->sftp->commands[0]);
        self::assertContains("head -c 5 '/path/to/dump.dump.tmp' | grep -q \"PGDMP\" && echo \"1\" || echo \"0\"", $this->sftp->commands);
        self::assertContains("mv '/path/to/dump.dump.tmp' '/path/to/dump.dump'", $this->sftp->commands);
    }

    public function testItExcludesTables(): void
    {
        $database = new DatabaseSettings('shop', 'secret', excludedTables: DatabaseSettings::parseExcludedTables('sessions, cache'));

        self::assertStringContainsString(" -Fc -b  -T 'sessions' -T 'cache' 'shop' > ", RemoteCommands::postgresDumpCommand($database, '/tmp/a', '/tmp/b'));
        self::assertStringContainsString("--events  --ignore-table='shop.sessions' --ignore-table='shop.cache' 'shop' > ", RemoteCommands::mysqlDumpCommand($database, '/tmp/cnf', '/tmp/a', '/tmp/b'));
    }

    public function testItRejectsADumpWithoutThePostgresqlSignature(): void
    {
        $this->recordSuccessfulDump();
        $this->sftp->on('/^head -c 5/', '0');

        $this->expectException(DatabaseDumpException::class);
        $this->commands->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'secret'), DatabaseSettings::TYPE_POSTGRESQL, '/path/to/dump.dump');
    }

    public function testItRejectsADumpThatWroteErrors(): void
    {
        $this->recordSuccessfulDump();
        $this->sftp->on('/^cat .*error\.log/', 'pg_dump: error: connection refused');

        try {
            $this->commands->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'secret'), DatabaseSettings::TYPE_POSTGRESQL, '/path/to/dump.dump');
            self::fail('The dump should fail.');
        } catch (DatabaseDumpException $exception) {
            self::assertSame('Error during database dump: pg_dump: error: connection refused', $exception->getMessage());
        }
    }

    public function testItAcceptsTheWarningsOfMysqldump(): void
    {
        $this->recordSuccessfulDump();
        $this->sftp->on('/^cat .*error\.log/', 'mysqldump: [Warning] Using a password on the command line interface can be insecure.');

        $this->commands->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'secret'), DatabaseSettings::TYPE_MYSQL, '/path/to/dump.sql');

        self::assertContains("mv '/path/to/dump.sql.tmp' '/path/to/dump.sql'", $this->sftp->commands);
    }

    public function testItRejectsAnEmptyDumpAndRemovesTheOptionFile(): void
    {
        $this->recordSuccessfulDump();
        $this->sftp->on('/^stat -c/', '0');

        try {
            $this->commands->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'secret'), DatabaseSettings::TYPE_MYSQL, '/path/to/dump.sql');
            self::fail('The dump should fail.');
        } catch (DatabaseDumpException $exception) {
            self::assertSame('Database dump file was not created or is empty.', $exception->getMessage());
        }
        self::assertStringStartsWith("rm -f '/tmp/.my.cnf.", (string) end($this->sftp->commands));
    }

    public function testItRunsTheDumpWithTheJobTimeoutThenRestoresTheSshTimeout(): void
    {
        $this->recordSuccessfulDump();
        $commands = new RemoteCommands(new NullLogger(), new EngineSettings(sshCommandTimeout: 120, longCommandTimeout: 900));

        $commands->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'secret'), DatabaseSettings::TYPE_POSTGRESQL, '/path/to/dump.dump');

        self::assertSame([900, 120], $this->sftp->timeouts);
    }

    public function testItFailsWhenALongCommandTimesOut(): void
    {
        $this->recordSuccessfulDump();
        $this->sftp->timedOut = true;

        $this->expectException(BackupException::class);
        $this->expectExceptionMessageIsOrContains('The remote command did not finish within 1800 seconds.');
        $this->commands->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'secret'), DatabaseSettings::TYPE_POSTGRESQL, '/path/to/dump.dump');
    }

    public function testItDoesNotLogTheDatabasePassword(): void
    {
        $this->recordSuccessfulDump();
        $logger = new class () extends AbstractLogger {
            /** @var list<array<mixed>> */
            public array $contexts = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->contexts[] = $context;
            }
        };

        new RemoteCommands($logger)->dumpDatabase($this->sftp, new DatabaseSettings('testdb', 'S3cret-pass', 'backup_user'), DatabaseSettings::TYPE_POSTGRESQL, '/path/to/dump.dump');

        $logged = json_encode($logger->contexts, \JSON_THROW_ON_ERROR);
        self::assertStringContainsString("PGPASSWORD='********'", $logged);
        self::assertStringNotContainsString('S3cret-pass', $logged);
    }

    public function testItNamesDumpFilesAfterTheDatabaseType(): void
    {
        self::assertSame('dump', RemoteCommands::dumpFileExtension(DatabaseSettings::TYPE_POSTGRESQL));
        self::assertSame('sql', RemoteCommands::dumpFileExtension(DatabaseSettings::TYPE_MYSQL));
    }

    public function testItDetectsMysqlThenPostgresql(): void
    {
        $this->sftp->on('/^mysql --version/', 'bash: mysql: command not found')->on('/^psql --version/', 'psql (PostgreSQL) 17.2');
        self::assertSame(DatabaseSettings::TYPE_POSTGRESQL, $this->commands->detectDatabaseType($this->sftp));

        $this->sftp->on('/^mysql --version/', 'mysql  Ver 8.0.36');
        self::assertSame(DatabaseSettings::TYPE_MYSQL, $this->commands->detectDatabaseType($this->sftp));

        $this->sftp->on('/^mysql --version/', '')->on('/^psql --version/', '');
        $this->expectException(DatabaseDumpException::class);
        $this->commands->detectDatabaseType($this->sftp);
    }

    public function testItBuildsTheEncryptionCommandOfLaravel(): void
    {
        $command = RemoteCommands::encryptCommand('/tmp/backup.zip', "pa'ss", str_repeat("\x01", 16));

        self::assertSame(
            "openssl enc -aes-256-cbc -in '/tmp/backup.zip' -out '/tmp/backup.zip'.enc -pass pass:'pa'\\''ss' -pbkdf2 -iter 100000 -nosalt && "
            ."echo -n 01010101010101010101010101010101 | xxd -r -p | cat - '/tmp/backup.zip'.enc > '/tmp/backup.zip'.tmp && "
            ."mv '/tmp/backup.zip'.tmp '/tmp/backup.zip' && rm '/tmp/backup.zip'.enc",
            $command,
        );
    }

    public function testItEncryptsWithARandomIv(): void
    {
        $this->sftp->on('/^command -v openssl/', '/usr/bin/openssl');

        $this->commands->encryptFile($this->sftp, '/tmp/a.zip', 'secret');
        $this->commands->encryptFile($this->sftp, '/tmp/a.zip', 'secret');

        $encryptions = array_values(array_filter($this->sftp->commands, static fn (string $command): bool => str_starts_with($command, 'openssl enc')));
        self::assertCount(2, $encryptions);
        self::assertNotSame($encryptions[0], $encryptions[1]);
    }

    public function testItRefusesToEncryptWithoutOpenssl(): void
    {
        $this->expectExceptionMessageIsOrContains('Required openssl command not found on the remote system.');
        $this->commands->encryptFile($this->sftp, '/tmp/a.zip', 'secret');
    }

    public function testItReportsAnEncryptionError(): void
    {
        $this->sftp->on('/^command -v openssl/', '/usr/bin/openssl')->on('/^openssl enc/', 'error writing output file');

        $this->expectExceptionMessageIsOrContains('Failed to encrypt the backup file: error writing output file');
        $this->commands->encryptFile($this->sftp, '/tmp/a.zip', 'secret');
    }

    public function testItZipsADirectory(): void
    {
        $this->recordSuccessfulZip();

        $this->commands->zipDirectory($this->sftp, '/var/www', '/tmp/backup.zip', ['cache/*']);

        self::assertContains("cd '/var/www' && zip -rX '/tmp/backup.zip' . --exclude='cache/*' 2>&1 | grep -v \"adding: \" | grep -v \"deflated\" > '/tmp/backup.zip.log'", $this->sftp->commands);
        self::assertContains("rm -f '/tmp/backup.zip.log' 2>/dev/null", $this->sftp->commands);
    }

    public function testItAddsTheLaravelExclusionsAndSymlinks(): void
    {
        foreach (['artisan', 'composer.json', 'package.json'] as $file) {
            $this->sftp->files['/var/www/'.$file] = '';
        }
        $this->sftp->on('/^find /', "public/storage\nsome/other/link\n");

        $excluded = $this->commands->excludedDirectories($this->sftp, '/var/www');

        self::assertSame([...RemoteCommands::LARAVEL_EXCLUSIONS, 'public/storage', 'some/other/link'], $excluded);
        self::assertSame([], $this->commands->excludedDirectories($this->sftp, '/srv/other'));
    }

    public function testItFailsWhenTheZipLogReportsAnError(): void
    {
        $this->recordSuccessfulZip();
        $this->sftp->on('/^cat .*\.log/', 'zip error: Nothing to do!');

        $this->expectException(ArchiveException::class);
        $this->expectExceptionMessageIsOrContains('Failed to zip the directory after multiple attempts: zip error: Nothing to do!');
        $this->commands->zipDirectory($this->sftp, '/var/www', '/tmp/backup.zip');
    }

    public function testItFailsWhenTheZipFileIsMissing(): void
    {
        $this->recordSuccessfulZip();
        $this->sftp->on('/^test -f/', '');

        $this->expectExceptionMessageIsOrContains('Zip file does not exist or is empty after zipping.');
        $this->commands->zipDirectory($this->sftp, '/var/www', '/tmp/backup.zip');
    }

    public function testItFailsWithoutEnoughDiskSpace(): void
    {
        $this->recordSuccessfulZip();
        $this->sftp->on('/^df -P/', '1');

        $this->expectExceptionMessageIsOrContains('Not enough disk space to create the zip file.');
        $this->commands->zipDirectory($this->sftp, '/var/www', '/tmp/backup.zip');
    }

    public function testItRetriesTheZipCommand(): void
    {
        $this->recordSuccessfulZip();
        $this->sftp->on('/zip -rX/', false);

        try {
            $this->commands->zipDirectory($this->sftp, '/var/www', '/tmp/backup.zip');
            self::fail('The zip should fail.');
        } catch (ArchiveException) {
        }
        self::assertCount(3, array_filter($this->sftp->commands, static fn (string $command): bool => str_contains($command, 'zip -rX')));
    }

    public function testItNeedsAnOpenConnection(): void
    {
        $this->sftp->connected = false;

        $this->expectException(SshConnectionException::class);
        $this->commands->pathExists($this->sftp, '/var/www');
    }

    public function testItMeasuresADirectoryWithDu(): void
    {
        $this->sftp->on('/^du --version/', 'du (GNU coreutils) 9.4')->on('/^du -sb/', "4096\n");

        self::assertSame(4096, $this->commands->directorySize($this->sftp, '/var/www'));
        self::assertContains("du -sb '/var/www' | cut -f1", $this->sftp->commands);

        $this->sftp->on('/^du --version/', '');
        $this->expectExceptionMessageIsOrContains('The du command is not available on the remote server.');
        $this->commands->directorySize($this->sftp, '/var/www');
    }

    public function testItRunsAScriptFromATemporaryFile(): void
    {
        $this->sftp->on('/^\/tmp\/script_[0-9a-f-]{36} 2>&1$/', "maintenance on\n");

        $output = $this->commands->runScript($this->sftp, new ScriptSettings('id', 'Maintenance', "#!/bin/sh\necho maintenance on"));

        self::assertSame("maintenance on\n", $output);
        self::assertSame("#!/bin/sh\necho maintenance on", reset($this->sftp->files));
        self::assertMatchesRegularExpression('/^chmod \+x \/tmp\/script_/', $this->sftp->commands[0]);
        self::assertMatchesRegularExpression('/^rm -f \/tmp\/script_/', $this->sftp->commands[2]);
    }

    public function testItReportsAScriptThatCannotBeUploaded(): void
    {
        $this->sftp->failPut = true;
        $this->sftp->lastError = 'Permission denied';

        $this->expectExceptionMessageIsOrContains('Script execution failed: Unable to upload the script: Permission denied');
        $this->commands->runScript($this->sftp, new ScriptSettings('id', 'Maintenance', 'true'));
    }

    /**
     * Laravel passait la clé par preg_quote() à sed, qui lit « \+ » comme un opérateur :
     * une clé contenant « + » n'était jamais retirée.
     */
    public function testItRemovesTheVanguardKeyEvenWithAPlusSign(): void
    {
        $vanguard = 'ssh-rsa AAAAB3Nza+C1yc2E/AAAQ== worker@vanguard.test';
        $other = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5 admin@laptop';
        $this->sftp->files['.ssh/authorized_keys'] = $other."\n".'no-pty ssh-rsa AAAAB3Nza+C1yc2E/AAAQ== old-comment'."\n";

        self::assertTrue($this->commands->removeAuthorizedKey($this->sftp, $vanguard."\n"));
        self::assertSame($other."\n", $this->sftp->get('.ssh/authorized_keys'));
        self::assertFalse($this->commands->removeAuthorizedKey($this->sftp, $vanguard));
    }

    public function testItIgnoresAServerWithoutAuthorizedKeys(): void
    {
        self::assertFalse($this->commands->removeAuthorizedKey($this->sftp, 'ssh-rsa AAAA worker@vanguard.test'));
    }

    private function recordSuccessfulDump(): void
    {
        $this->sftp
            ->on('/^head -/', '1')
            ->on('/^tail -n 10/', '1')
            ->on('/^stat -c/', '1024');
    }

    private function recordSuccessfulZip(): void
    {
        $this->sftp
            ->on('/^du -sb/', '2048')
            ->on('/^df -P/', '1000')
            ->on('/^test -f/', '1024');
    }

    private function firstCommandStartingWith(string $prefix): string
    {
        foreach ($this->sftp->commands as $command) {
            if (str_starts_with($command, $prefix)) {
                return $command;
            }
        }
        self::fail('No command starts with '.$prefix);
    }
}
