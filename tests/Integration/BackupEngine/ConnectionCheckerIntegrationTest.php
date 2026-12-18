<?php

declare(strict_types=1);

namespace App\Tests\Integration\BackupEngine;

use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Destination\DefaultDestinationFactory;
use App\BackupEngine\Exception\DestinationException;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ServerSettings;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Contrôles de connexion sur les services Docker.
 */
final class ConnectionCheckerIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        DockerServices::skipUnlessAvailable($this);
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testTheBackupTargetIsReachable(): void
    {
        $this->checker()->checkServer(DockerServices::target());
    }

    public function testAClosedPortIsUnreachable(): void
    {
        $this->expectException(SshConnectionException::class);
        $this->checker()->checkServer(new ServerSettings(DockerServices::HOST, 1, 'vanguard'));
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testGarageIsReachable(): void
    {
        $this->checker()->checkDestination(DockerServices::garage());
    }

    public function testGarageRefusesAWrongKey(): void
    {
        $garage = DockerServices::garage();

        $this->expectException(DestinationException::class);
        $this->expectExceptionMessageIsOrContains('Failed to list buckets');
        $this->checker()->checkDestination(new DestinationSettings(
            type: $garage->type,
            label: $garage->label,
            s3AccessKey: 'GK00000000000000000000000000',
            s3SecretKey: str_repeat('0', 64),
            s3BucketName: $garage->s3BucketName,
            s3Region: $garage->s3Region,
            s3Endpoint: $garage->s3Endpoint,
            s3PathStyleEndpoint: true,
        ));
    }

    #[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
    public function testTheSftpDestinationIsWritable(): void
    {
        $this->checker()->checkDestination(DockerServices::sftp());
    }

    private function checker(): ConnectionChecker
    {
        return new ConnectionChecker(DockerServices::connector(), new DefaultDestinationFactory(DockerServices::connector(), new NullLogger()), new NullLogger());
    }
}
