<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Destination;

use App\BackupEngine\Destination\LocalDestination;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests Laravel : tests/Unit/Services/Backup/Destinations/LocalTest.php.
 */
final class LocalDestinationTest extends TestCase
{
    private FakeSftpClient $sftp;

    private LocalDestination $destination;

    protected function setUp(): void
    {
        $this->sftp = new FakeSftpClient();
        $this->destination = new LocalDestination($this->sftp, '/var/backups', new NullLogger(), 0);
    }

    public function testItBuildsThePathInTheStorageDirectory(): void
    {
        self::assertSame('/var/backups/backup.zip', $this->destination->fullPath('backup.zip'));
        self::assertSame('/var/backups/site/backup.zip', $this->destination->fullPath('backup.zip', 'site/'));
        self::assertSame('/var/backups/site/backup.zip', $this->destination->fullPath('backup.zip', '/var/backups/site'));
    }

    public function testItCopiesTheFileOnTheServer(): void
    {
        $this->sftp->on('/^cp /', "OK\n");

        self::assertTrue($this->destination->upload($this->sftp, '/tmp/backup.zip', 'backup.zip', '/var/backups'));

        self::assertSame(['/var/backups'], $this->sftp->directories);
        self::assertContains("cp '/tmp/backup.zip' '/var/backups/backup.zip' && echo OK", $this->sftp->commands);
    }

    public function testItFailsQuicklyWhenTheCopyFails(): void
    {
        $this->sftp->on('/^ls -la/', 'drwx------ .');

        self::assertFalse($this->destination->upload($this->sftp, '/tmp/backup.zip', 'backup.zip', null));
        self::assertCount(3, preg_grep('/^cp /', $this->sftp->commands) ?: []);
    }

    public function testItListsTheMatchingFilesNewestFirst(): void
    {
        $this->sftp->on('/^find /', "/var/backups/backup_7_1.zip\n/var/backups/backup_7_2.zip\n/var/backups/other.txt\n");
        $this->sftp->files['/var/backups/backup_7_1.zip'] = '';
        $this->sftp->files['/var/backups/backup_7_2.zip'] = '';
        $this->sftp->mtimes['/var/backups/backup_7_1.zip'] = 100;
        $this->sftp->mtimes['/var/backups/backup_7_2.zip'] = 200;

        self::assertSame(['backup_7_2.zip', 'backup_7_1.zip'], $this->destination->listFiles('*backup_7_*.zip'));
        self::assertSame("find '/var/backups' -type f", $this->sftp->commands[0]);
    }

    public function testItDeletesAFile(): void
    {
        $this->sftp->files['/var/backups/backup.zip'] = '';

        $this->destination->deleteFile('backup.zip');

        self::assertSame([], $this->sftp->files);
    }
}
