<?php

declare(strict_types=1);

use App\Actions\BackupDestinations\CheckSftpConnection;
use App\Events\BackupDestinationConnectionCheck;
use App\Exceptions\SFTPConnectionException;
use App\Jobs\CheckBackupDestinationSftpConnectionJob;
use App\Jobs\CheckBackupDestinationsS3ConnectionJob;
use App\Models\BackupDestination;
use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\SftpConnector;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use phpseclib3\Crypt\Common\PrivateKey;
use phpseclib3\Crypt\EC;

/**
 * Point the SSH key configuration at a throwaway key, so the real keys of
 * storage/app/ssh are never touched.
 */
function use_throwaway_ssh_key(): void
{
    $directory = sys_get_temp_dir() . '/vanguard-sftp-test-' . bin2hex(random_bytes(4));
    mkdir($directory);

    $privateKey = EC::createKey('Ed25519')->withPassword('test-passphrase');
    file_put_contents($directory . '/key', $privateKey->toString('OpenSSH'));
    file_put_contents($directory . '/key.pub', $privateKey->getPublicKey()->toString('OpenSSH'));

    config([
        'app.ssh.private_key' => $directory . '/key',
        'app.ssh.public_key' => $directory . '/key.pub',
        'app.ssh.passphrase' => 'test-passphrase',
    ]);
}

beforeEach(function (): void {
    use_throwaway_ssh_key();

    $this->destination = BackupDestination::factory()->sftp()->create([
        'sftp_host' => 'backup.example.com',
        'sftp_port' => 2222,
        'sftp_username' => 'backups',
        'sftp_path' => '/srv/backups',
    ]);
});

afterEach(function (): void {
    Mockery::close();
});

describe('connector', function (): void {
    it('logs in to the destination with the Vanguard key', function (): void {
        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->once()->with('backups', Mockery::type(PrivateKey::class))->andReturn(true);
        $connectedTo = null;

        $connector = new SftpConnector(function (string $host, int $port, int $timeout) use ($sftp, &$connectedTo): SFTPInterface {
            $connectedTo = [$host, $port];

            return $sftp;
        });

        expect($connector->connect($this->destination))->toBe($sftp)
            ->and($connectedTo)->toBe(['backup.example.com', 2222]);
    });

    it('uses port 22 when none is set', function (): void {
        $this->destination->update(['sftp_port' => null]);
        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->andReturn(true);
        $port = null;

        (new SftpConnector(function (string $host, int $p) use ($sftp, &$port): SFTPInterface {
            $port = $p;

            return $sftp;
        }))->connect($this->destination);

        expect($port)->toBe(22);
    });

    it('throws when the login is refused', function (): void {
        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->andReturn(false);
        $sftp->shouldReceive('getLastError')->andReturn('Permission denied');

        (new SftpConnector(fn (): SFTPInterface => $sftp))->connect($this->destination);
    })->throws(SFTPConnectionException::class, 'authorized_keys');

    it('throws when the server cannot be reached', function (): void {
        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->andThrow(new UnexpectedValueException('Cannot connect to backup.example.com:2222'));

        (new SftpConnector(fn (): SFTPInterface => $sftp))->connect($this->destination);
    })->throws(SFTPConnectionException::class, 'Cannot connect');

    it('refuses a destination that is not an SFTP one', function (): void {
        $s3 = BackupDestination::factory()->create();

        (new SftpConnector(fn (): SFTPInterface => Mockery::mock(SFTPInterface::class)))->connect($s3);
    })->throws(SFTPConnectionException::class);
});

describe('connection check', function (): void {
    function bind_destination_sftp(SFTPInterface $sftp): void
    {
        app()->instance(SftpConnector::class, new SftpConnector(fn (): SFTPInterface => $sftp));
    }

    it('marks the destination reachable when its directory is writable', function (): void {
        Event::fake([BackupDestinationConnectionCheck::class]);

        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->andReturn(true);
        $sftp->shouldReceive('stat')->with('/srv/backups')->andReturn(['type' => 2]);
        $sftp->shouldReceive('put')->once()->with(Mockery::pattern('#^/srv/backups/\.vanguard-connection-check-#'), 'vanguard')->andReturn(true);
        $sftp->shouldReceive('delete')->once()->with(Mockery::pattern('#^/srv/backups/\.vanguard-connection-check-#'), false)->andReturn(true);
        bind_destination_sftp($sftp);

        expect(app(CheckSftpConnection::class)->handle($this->destination))->toBeTrue()
            ->and($this->destination->fresh()->status)->toBe(BackupDestination::STATUS_REACHABLE);

        Event::assertDispatched(BackupDestinationConnectionCheck::class, fn ($event): bool => $event->status === BackupDestination::STATUS_REACHABLE);
    });

    it('marks the destination unreachable when its directory is not writable', function (): void {
        Event::fake([BackupDestinationConnectionCheck::class]);

        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->andReturn(true);
        $sftp->shouldReceive('stat')->andReturn(['type' => 2]);
        $sftp->shouldReceive('put')->andReturn(false);
        $sftp->shouldReceive('getLastError')->andReturn('Permission denied');
        bind_destination_sftp($sftp);

        expect(app(CheckSftpConnection::class)->handle($this->destination))->toBeFalse()
            ->and($this->destination->fresh()->status)->toBe(BackupDestination::STATUS_UNREACHABLE);
    });

    it('marks the destination unreachable when the login is refused', function (): void {
        Event::fake([BackupDestinationConnectionCheck::class]);

        $sftp = Mockery::mock(SFTPInterface::class);
        $sftp->shouldReceive('login')->andReturn(false);
        $sftp->shouldReceive('getLastError')->andReturn('Permission denied');
        bind_destination_sftp($sftp);

        expect(app(CheckSftpConnection::class)->handle($this->destination))->toBeFalse()
            ->and($this->destination->fresh()->status)->toBe(BackupDestination::STATUS_UNREACHABLE);

        Event::assertDispatched(BackupDestinationConnectionCheck::class, fn ($event): bool => $event->status === BackupDestination::STATUS_UNREACHABLE);
    });

    it('skips destinations that are not SFTP ones', function (): void {
        $s3 = BackupDestination::factory()->create(['status' => BackupDestination::STATUS_UNKNOWN]);

        expect(app(CheckSftpConnection::class)->handle($s3))->toBeFalse()
            ->and($s3->fresh()->status)->toBe(BackupDestination::STATUS_UNKNOWN);
    });

    it('queues the check from the destination', function (): void {
        Bus::fake();

        $this->destination->run();

        Bus::assertDispatched(CheckBackupDestinationSftpConnectionJob::class, fn ($job): bool => $job->queue === 'connectivity-checks'
            && $job->backupDestination->is($this->destination));
        Bus::assertNotDispatched(CheckBackupDestinationsS3ConnectionJob::class);
    });

    it('includes SFTP destinations in the periodic check', function (): void {
        Bus::fake();

        $this->artisan('vanguard:ensure-connection-to-backup-destinations')->assertSuccessful();

        Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->contains(
            fn ($job): bool => $job instanceof CheckBackupDestinationSftpConnectionJob && $job->backupDestination->is($this->destination)
        ));
    });
});
