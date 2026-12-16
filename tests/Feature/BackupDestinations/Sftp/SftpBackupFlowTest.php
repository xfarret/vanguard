<?php

declare(strict_types=1);

use App\Models\BackupDestination;
use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\Contracts\BackupDestinationInterface;
use App\Services\Backup\Destinations\Sftp;
use App\Services\Backup\Destinations\SftpConnector;
use Tests\Unit\Services\Backup\BackupTestClass;

beforeEach(function (): void {
    Event::fake();

    $this->destination = BackupDestination::factory()->sftp()->create(['sftp_path' => '/srv/backups']);

    $this->destinationSftp = Mockery::mock(SFTPInterface::class);
    $this->destinationSftp->shouldReceive('getLastError')->andReturn('')->byDefault();

    $connector = Mockery::mock(SftpConnector::class);
    $connector->shouldReceive('connect')->with(Mockery::on(fn ($d): bool => $d->is($this->destination)))->andReturn($this->destinationSftp);

    $this->backup = Mockery::mock(BackupTestClass::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $this->backup->shouldReceive('createSftpConnector')->andReturn($connector);
});

afterEach(function (): void {
    Mockery::close();
});

it('sends the backup file to the SFTP destination', function (): void {
    $sourceSftp = Mockery::mock(SFTPInterface::class);
    $sourceSftp->shouldReceive('get')->andReturnUsing(fn (string $remote, string $local): bool => (bool) file_put_contents($local, 'dump'));

    $this->destinationSftp->shouldReceive('stat')->with('/srv/backups/site-a')->andReturn(['type' => 2]);
    $this->destinationSftp->shouldReceive('put')->once()
        ->with('/srv/backups/site-a/backup_1_20261215.sql', Mockery::type('string'), Mockery::any())
        ->andReturn(true);

    $result = $this->backup->backupDestinationDriver('sftp', $sourceSftp, '/tmp/backup_1_20261215.sql', $this->destination, 'backup_1_20261215.sql', '/site-a');

    expect($result)->toBeTrue();
});

it('sends the backup file to the base directory when the task has no store path', function (): void {
    $sourceSftp = Mockery::mock(SFTPInterface::class);
    $sourceSftp->shouldReceive('get')->andReturnUsing(fn (string $remote, string $local): bool => (bool) file_put_contents($local, 'dump'));

    $this->destinationSftp->shouldReceive('stat')->with('/srv/backups')->andReturn(['type' => 2]);
    $this->destinationSftp->shouldReceive('put')->once()->with('/srv/backups/backup_1.zip', Mockery::type('string'), Mockery::any())->andReturn(true);

    expect($this->backup->backupDestinationDriver('sftp', $sourceSftp, '/tmp/backup_1.zip', $this->destination, 'backup_1.zip', null))->toBeTrue();
});

it('creates an SFTP destination instance that lists the store path of the task', function (): void {
    $instance = $this->backup->createBackupDestinationInstance($this->destination, '/site-a');

    $this->destinationSftp->shouldReceive('rawlist')->once()->with('/srv/backups/site-a')->andReturn([]);

    expect($instance)->toBeInstanceOf(Sftp::class)
        ->and($instance->listFiles('backup_1_*.zip'))->toBe([]);
});

it('rotates old backups listed as plain paths', function (): void {
    $destination = Mockery::mock(BackupDestinationInterface::class);
    $destination->shouldReceive('listFiles')->with('*backup_1_*.zip')->andReturn([
        '/srv/backups/backup_1_3.zip',
        '/srv/backups/backup_1_2.zip',
        '/srv/backups/backup_1_1.zip',
    ]);
    $destination->shouldReceive('deleteFile')->once()->with('/srv/backups/backup_1_1.zip');

    (fn () => $this->rotateOldBackups($destination, 1, 2, '.zip', 'backup_'))->call($this->backup);
});

it('keeps rotating old backups listed as S3 objects', function (): void {
    $destination = Mockery::mock(BackupDestinationInterface::class);
    $destination->shouldReceive('listFiles')->andReturn([
        ['Key' => 'backup_1_2.zip'],
        ['Key' => 'backup_1_1.zip'],
    ]);
    $destination->shouldReceive('deleteFile')->once()->with('backup_1_1.zip');

    (fn () => $this->rotateOldBackups($destination, 1, 1, '.zip', 'backup_'))->call($this->backup);
});

it('refuses a local destination without a store path', function (): void {
    $local = BackupDestination::factory()->create(['type' => 'local']);

    $this->backup->backupDestinationDriver('local', Mockery::mock(SFTPInterface::class), '/tmp/backup.zip', $local, 'backup.zip', null);
})->throws(RuntimeException::class, 'store path is required');
