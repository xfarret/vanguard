<?php

declare(strict_types=1);

use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\Sftp;
use phpseclib3\Net\SFTP as PhpseclibSftp;

beforeEach(function (): void {
    $this->destinationSftp = Mockery::mock(SFTPInterface::class);
    $this->destinationSftp->shouldReceive('getLastError')->andReturn('')->byDefault();
    $this->sftp = new Sftp($this->destinationSftp, '/var/backups/vanguard');
});

afterEach(function (): void {
    Mockery::close();
});

describe('full path', function (): void {
    it('puts the file in the base directory without a store path', function (): void {
        expect($this->sftp->getFullPath('backup.zip'))->toBe('/var/backups/vanguard/backup.zip')
            ->and($this->sftp->getFullPath('backup.zip', ''))->toBe('/var/backups/vanguard/backup.zip')
            ->and($this->sftp->getFullPath('backup.zip', '/'))->toBe('/var/backups/vanguard/backup.zip');
    });

    it('puts the file in a sub-directory of the base directory', function (): void {
        expect($this->sftp->getFullPath('backup.zip', 'site-a'))->toBe('/var/backups/vanguard/site-a/backup.zip')
            ->and($this->sftp->getFullPath('backup.zip', '/site-a/db/'))->toBe('/var/backups/vanguard/site-a/db/backup.zip');
    });

    it('does not repeat the base directory', function (): void {
        expect($this->sftp->getFullPath('backup.zip', '/var/backups/vanguard/site-a'))->toBe('/var/backups/vanguard/site-a/backup.zip')
            ->and($this->sftp->getFullPath('backup.zip', '/var/backups/vanguard'))->toBe('/var/backups/vanguard/backup.zip');
    });

    it('does not mistake a sibling directory for the base directory', function (): void {
        expect($this->sftp->getFullPath('backup.zip', '/var/backups/vanguard-old'))->toBe('/var/backups/vanguard/var/backups/vanguard-old/backup.zip');
    });

    it('accepts the root as base directory', function (): void {
        $sftp = new Sftp($this->destinationSftp, '/');

        expect($sftp->getFullPath('backup.zip', 'site-a'))->toBe('/site-a/backup.zip');
    });
});

describe('streaming', function (): void {
    beforeEach(function (): void {
        $this->tempFile = tempnam(sys_get_temp_dir(), 'sftp-test');
        $this->sourceSftp = Mockery::mock(SFTPInterface::class);
        $this->sourceSftp->shouldReceive('get')
            ->with('/tmp/backup_1.zip', Mockery::type('string'))
            ->andReturnUsing(function (string $remote, string $local): bool {
                file_put_contents($local, 'backup content');

                return true;
            });
    });

    it('uploads the file from disk into the store path', function (): void {
        $this->destinationSftp->shouldReceive('stat')->with('/var/backups/vanguard/site-a')->andReturn(['type' => 2]);
        $this->destinationSftp->shouldReceive('put')
            ->once()
            ->withArgs(fn (string $remote, string $local, int $mode): bool => $remote === '/var/backups/vanguard/site-a/backup_1.zip'
                && $mode === PhpseclibSftp::SOURCE_LOCAL_FILE
                && file_get_contents($local) === 'backup content')
            ->andReturn(true);

        $result = $this->sftp->streamFiles($this->sourceSftp, '/tmp/backup_1.zip', 'backup_1.zip', 'site-a', 1, 0);

        expect($result)->toBeTrue();
    });

    it('creates the store path when it is missing', function (): void {
        $this->destinationSftp->shouldReceive('stat')->with('/var/backups/vanguard/site-a')->andReturn(false);
        $this->destinationSftp->shouldReceive('mkdir')->once()->with('/var/backups/vanguard/site-a', 0755, true)->andReturn(true);
        $this->destinationSftp->shouldReceive('put')->once()->andReturn(true);

        expect($this->sftp->streamFiles($this->sourceSftp, '/tmp/backup_1.zip', 'backup_1.zip', 'site-a', 1, 0))->toBeTrue();
    });

    it('fails without uploading when the store path cannot be created', function (): void {
        $this->destinationSftp->shouldReceive('stat')->andReturn(false);
        $this->destinationSftp->shouldReceive('mkdir')->andReturn(false);
        $this->destinationSftp->shouldNotReceive('put');

        expect($this->sftp->streamFiles($this->sourceSftp, '/tmp/backup_1.zip', 'backup_1.zip', 'site-a', 1, 0))->toBeFalse();
    });

    it('fails when the upload fails, after every attempt', function (): void {
        $this->destinationSftp->shouldReceive('stat')->andReturn(['type' => 2]);
        $this->destinationSftp->shouldReceive('put')->twice()->andReturn(false);

        expect($this->sftp->streamFiles($this->sourceSftp, '/tmp/backup_1.zip', 'backup_1.zip', null, 2, 0))->toBeFalse();
    });

    it('fails when the file cannot be read from the source server', function (): void {
        $sourceSftp = Mockery::mock(SFTPInterface::class);
        $sourceSftp->shouldReceive('get')->andReturn(false);
        $sourceSftp->shouldReceive('getLastError')->andReturn('No such file');
        $this->destinationSftp->shouldNotReceive('put');

        expect($this->sftp->streamFiles($sourceSftp, '/tmp/missing.zip', 'missing.zip', null, 1, 0))->toBeFalse();
    });

    it('removes the temporary file once uploaded', function (): void {
        $this->destinationSftp->shouldReceive('stat')->andReturn(['type' => 2]);
        $uploadedFrom = null;
        $this->destinationSftp->shouldReceive('put')
            ->andReturnUsing(function (string $remote, string $local) use (&$uploadedFrom): bool {
                $uploadedFrom = $local;

                return true;
            });

        $this->sftp->streamFiles($this->sourceSftp, '/tmp/backup_1.zip', 'backup_1.zip', null, 1, 0);

        expect($uploadedFrom)->not->toBeNull()
            ->and(file_exists($uploadedFrom))->toBeFalse();
    });
});

describe('rotation support', function (): void {
    it('lists the matching files of the store path, newest first', function (): void {
        $sftp = new Sftp($this->destinationSftp, '/var/backups/vanguard', 'site-a');

        $this->destinationSftp->shouldReceive('rawlist')->with('/var/backups/vanguard/site-a')->andReturn([
            '.' => ['type' => 2, 'mtime' => 0],
            '..' => ['type' => 2, 'mtime' => 0],
            'backup_7_20261201000000.zip' => ['type' => 1, 'mtime' => 100],
            'backup_7_20261203000000.zip' => ['type' => 1, 'mtime' => 300],
            'backup_7_20261202000000.zip' => ['type' => 1, 'mtime' => 200],
            'backup_70_20261204000000.zip' => ['type' => 1, 'mtime' => 400],
            'backup_7_20261205000000.sql' => ['type' => 1, 'mtime' => 500],
            'backup_7_folder.zip' => ['type' => 2, 'mtime' => 600],
        ]);

        expect($sftp->listFiles('backup_7_*.zip'))->toBe([
            '/var/backups/vanguard/site-a/backup_7_20261203000000.zip',
            '/var/backups/vanguard/site-a/backup_7_20261202000000.zip',
            '/var/backups/vanguard/site-a/backup_7_20261201000000.zip',
        ]);
    });

    it('lists nothing when the directory cannot be read', function (): void {
        $this->destinationSftp->shouldReceive('rawlist')->andReturn(false);

        expect($this->sftp->listFiles('backup_7_*.zip'))->toBe([]);
    });

    it('deletes a file by its full path', function (): void {
        $this->destinationSftp->shouldReceive('delete')->once()->with('/var/backups/vanguard/site-a/old.zip', false)->andReturn(true);

        $this->sftp->deleteFile('/var/backups/vanguard/site-a/old.zip');
    });

    it('deletes a file by its path relative to the base directory', function (): void {
        $this->destinationSftp->shouldReceive('delete')->once()->with('/var/backups/vanguard/old.zip', false)->andReturn(true);

        $this->sftp->deleteFile('old.zip');
    });

    it('throws when a file cannot be deleted', function (): void {
        $this->destinationSftp->shouldReceive('delete')->andReturn(false);

        $this->sftp->deleteFile('old.zip');
    })->throws(RuntimeException::class);
});
