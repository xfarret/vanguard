<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Destination;

use App\BackupEngine\Destination\DefaultDestinationFactory;
use App\BackupEngine\Destination\LocalDestination;
use App\BackupEngine\Destination\S3Destination;
use App\BackupEngine\Destination\SftpDestination;
use App\BackupEngine\Exception\DestinationException;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests Laravel : SftpBackupFlowTest et SftpConnectionTest (connexion à la destination).
 */
final class DefaultDestinationFactoryTest extends TestCase
{
    /** @var list<array{string, int, string}> */
    private array $connections = [];

    public function testItConnectsToAnSftpDestinationOnPort22ByDefault(): void
    {
        $destination = $this->factory()->create(new DestinationSettings(DestinationSettings::TYPE_SFTP, 'SFTP', sftpHost: 'backup.example', sftpUsername: 'store', sftpPath: '/data'), new FakeSftpClient(), 'site');

        self::assertInstanceOf(SftpDestination::class, $destination);
        self::assertSame([['backup.example', 22, 'store']], $this->connections);
        self::assertSame('/data/site/backup.zip', $destination->fullPath('backup.zip', 'site'));
    }

    public function testItBuildsTheS3Client(): void
    {
        $factory = $this->factory();
        $settings = new DestinationSettings(DestinationSettings::TYPE_CUSTOM_S3, 'Garage', 'key', 'secret', 'bucket', s3Endpoint: 'http://garage:3900', s3PathStyleEndpoint: true);

        self::assertInstanceOf(S3Destination::class, $factory->create($settings, new FakeSftpClient(), null));
        $configuration = $factory->s3Client($settings)->getConfiguration();
        self::assertSame('us-east-1', $configuration->get('region'));
        self::assertSame('http://garage:3900', $configuration->get('endpoint'));
        self::assertSame('true', $configuration->get('pathStyleEndpoint'));
        self::assertSame('key', $configuration->get('accessKeyId'));
        self::assertSame('eu-west-3', $factory->s3Client(new DestinationSettings(DestinationSettings::TYPE_S3, 'AWS', 'key', 'secret', 'bucket', 'eu-west-3'))->getConfiguration()->get('region'));
    }

    public function testItWritesLocalBackupsOnTheBackedUpServer(): void
    {
        self::assertInstanceOf(LocalDestination::class, $this->factory()->create(new DestinationSettings(DestinationSettings::TYPE_LOCAL, 'Disque'), new FakeSftpClient(), '/var/backups'));

        $this->expectException(DestinationException::class);
        $this->expectExceptionMessageIsOrContains('A store path is required for a local backup destination.');
        $this->factory()->create(new DestinationSettings(DestinationSettings::TYPE_LOCAL, 'Disque'), new FakeSftpClient(), null);
    }

    public function testItRefusesAnUnknownType(): void
    {
        $this->expectExceptionMessageIsOrContains('Unsupported destination driver: ftp');
        $this->factory()->create(new DestinationSettings('ftp', 'FTP'), new FakeSftpClient(), null);
    }

    private function factory(): DefaultDestinationFactory
    {
        $connector = new readonly class ($this) implements SshConnector {
            public function __construct(private DefaultDestinationFactoryTest $test)
            {
            }

            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                return $this->test->connect($host, $port, $username);
            }
        };

        return new DefaultDestinationFactory($connector, new NullLogger());
    }

    /**
     * @internal appelée par le faux connecteur
     */
    public function connect(string $host, int $port, string $username): SftpClient
    {
        $this->connections[] = [$host, $port, $username];

        return new FakeSftpClient();
    }
}
