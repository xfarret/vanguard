<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine;

use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Destination\DefaultDestinationFactory;
use App\BackupEngine\Exception\DestinationException;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ServerSettings;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * CheckRemoteServerConnection et CheckSftpConnection de Laravel. Le contrôle S3 est testé
 * sur Garage (tests/Integration/BackupEngine/ConnectionCheckerIntegrationTest).
 */
final class ConnectionCheckerTest extends TestCase
{
    private FakeSftpClient $sftp;

    /** @var list<array{string, int, string, int}> */
    private array $connections = [];

    private bool $refused = false;

    protected function setUp(): void
    {
        $this->sftp = new FakeSftpClient();
    }

    public function testAReachableServer(): void
    {
        $this->checker()->checkServer(new ServerSettings('10.0.0.1', 2222, 'deploy'));

        self::assertSame([['10.0.0.1', 2222, 'deploy', 30]], $this->connections);
    }

    public function testAnUnreachableServer(): void
    {
        $this->refused = true;

        $this->expectException(SshConnectionException::class);
        $this->checker()->checkServer(new ServerSettings('10.0.0.1', 22, 'deploy'));
    }

    public function testAWritableSftpDestination(): void
    {
        $this->sftp->directories[] = '/backups';

        $this->checker()->checkDestination($this->sftpSettings());

        self::assertSame([['sftp.example.com', 2022, 'backup', 30]], $this->connections);
        self::assertSame([], $this->sftp->files, 'Le fichier de contrôle est supprimé.');
    }

    public function testTheSftpDirectoryIsCreatedWhenMissing(): void
    {
        $this->checker()->checkDestination($this->sftpSettings());

        self::assertContains('/backups', $this->sftp->directories);
    }

    public function testASftpDestinationThatIsNotWritable(): void
    {
        $this->sftp->directories[] = '/backups';
        $this->sftp->failPut = true;

        $this->expectException(DestinationException::class);
        $this->expectExceptionMessageIsOrContains('The destination directory /backups is not writable');
        $this->checker()->checkDestination($this->sftpSettings());
    }

    public function testAnUnreachableSftpDestination(): void
    {
        $this->refused = true;

        $this->expectException(SshConnectionException::class);
        $this->checker()->checkDestination($this->sftpSettings());
    }

    public function testALocalDestinationIsNotChecked(): void
    {
        $this->expectException(DestinationException::class);
        $this->checker()->checkDestination(new DestinationSettings(type: DestinationSettings::TYPE_LOCAL, label: 'Local'));
    }

    /**
     * @internal appelée par le faux connecteur
     */
    public function connect(string $host, int $port, string $username, int $timeout): SftpClient
    {
        $this->connections[] = [$host, $port, $username, $timeout];
        if ($this->refused) {
            throw new SshConnectionException('SSH Login failed: refused');
        }

        return $this->sftp;
    }

    private function checker(): ConnectionChecker
    {
        $connector = new readonly class ($this) implements SshConnector {
            public function __construct(private ConnectionCheckerTest $test)
            {
            }

            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                return $this->test->connect($host, $port, $username, $timeout);
            }
        };

        return new ConnectionChecker($connector, new DefaultDestinationFactory($connector, new NullLogger()), new NullLogger());
    }

    private function sftpSettings(): DestinationSettings
    {
        return new DestinationSettings(type: DestinationSettings::TYPE_SFTP, label: 'SFTP', sftpHost: 'sftp.example.com', sftpPort: 2022, sftpUsername: 'backup', sftpPath: '/backups');
    }
}
