<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Connection;

use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Ssh\KeySshConnector;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Entity\BackupDestination;
use App\Entity\RemoteServer;
use App\Message\CheckBackupDestinationConnection;
use App\Message\CheckRemoteServerConnection;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * CheckRemoteServerConnectionTest, VerifyConnectionToRemoteServersCommandTest,
 * EnsureConnectionToBackupDestinationsCommandTest et ValidateS3ConnectionCommandTest de
 * Laravel. Le connecteur SSH est remplacé : aucun réseau.
 */
final class ConnectionCheckServiceTest extends KernelTestCase
{
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    private static bool $reachable = true;

    protected function setUp(): void
    {
        self::$reachable = true;
        self::getContainer()->set(KeySshConnector::class, new class () implements SshConnector {
            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                if (!ConnectionCheckServiceTest::reachable()) {
                    throw new SshConnectionException('SSH Login failed: refused');
                }
                $sftp = new FakeSftpClient();
                $sftp->directories[] = '/backups';

                return $sftp;
            }
        });
    }

    public static function reachable(): bool
    {
        return self::$reachable;
    }

    public function testTheServersAreCheckedThroughTheAsyncTransport(): void
    {
        $online = RemoteServerFactory::createOne(['connectivityStatus' => RemoteServer::STATUS_OFFLINE]);
        RemoteServerFactory::createOne();

        $result = self::runCommand('vanguard:verify-connection-to-remote-servers');
        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('Dispatched 2 remote server connection checks.', $result->getDisplay());
        self::assertQueuedMessageCount(2, 'async', CheckRemoteServerConnection::class);

        self::consumeQueuedMessages('async');
        self::assertSame(RemoteServer::STATUS_ONLINE, RemoteServerFactory::find($online->getId())->getConnectivityStatus());
    }

    public function testAnUnreachableServerIsMarkedOffline(): void
    {
        self::$reachable = false;
        $server = RemoteServerFactory::createOne(['connectivityStatus' => RemoteServer::STATUS_ONLINE]);

        self::runCommand('vanguard:verify-connection-to-remote-servers');
        self::consumeQueuedMessages('async');

        self::assertSame(RemoteServer::STATUS_OFFLINE, RemoteServerFactory::find($server->getId())->getConnectivityStatus());
    }

    public function testNoServer(): void
    {
        $result = self::runCommand('vanguard:verify-connection-to-remote-servers');

        self::assertStringContainsString('No remote servers found. Exiting...', $result->getDisplay());
        self::assertQueuedMessageCount(0, 'async');
    }

    public function testOnlyS3AndSftpDestinationsAreChecked(): void
    {
        $s3 = BackupDestinationFactory::createOne(['type' => BackupDestination::TYPE_S3]);
        $customS3 = BackupDestinationFactory::createOne(['type' => BackupDestination::TYPE_CUSTOM_S3]);
        $sftp = $this->sftpDestination();
        BackupDestinationFactory::createOne(['type' => BackupDestination::TYPE_LOCAL]);

        $result = self::runCommand('vanguard:ensure-connection-to-backup-destinations');

        $this->assertCommandIsSuccessful($result);
        self::assertStringContainsString('Checking connection to eligible backup destinations...', $result->getDisplay());
        $ids = [];
        foreach (self::getQueuedMessages('async') as $envelope) {
            $message = $envelope->getMessage();
            self::assertInstanceOf(CheckBackupDestinationConnection::class, $message);
            $ids[] = $message->backupDestinationId;
        }
        self::assertSame([$s3->getId(), $customS3->getId(), $sftp->getId()], $ids);
    }

    public function testASftpDestinationIsMarkedReachable(): void
    {
        $sftp = $this->sftpDestination();

        self::getContainer()->get('messenger.default_bus')->dispatch(new CheckBackupDestinationConnection((int) $sftp->getId()));
        self::consumeQueuedMessages('async');

        self::assertSame(BackupDestination::STATUS_REACHABLE, BackupDestinationFactory::find($sftp->getId())->getStatus());
    }

    public function testAnUnreachableSftpDestinationIsMarkedUnreachable(): void
    {
        self::$reachable = false;
        $sftp = $this->sftpDestination();

        self::getContainer()->get('messenger.default_bus')->dispatch(new CheckBackupDestinationConnection((int) $sftp->getId()));
        self::consumeQueuedMessages('async');

        self::assertSame(BackupDestination::STATUS_UNREACHABLE, BackupDestinationFactory::find($sftp->getId())->getStatus());
    }

    public function testNoDestination(): void
    {
        $result = self::runCommand('vanguard:ensure-connection-to-backup-destinations');

        self::assertStringContainsString('No backup destinations found.', $result->getDisplay());
    }

    public function testNoEligibleDestination(): void
    {
        BackupDestinationFactory::createOne(['type' => BackupDestination::TYPE_LOCAL]);

        $result = self::runCommand('vanguard:ensure-connection-to-backup-destinations');

        self::assertStringContainsString('No eligible backup destinations found.', $result->getDisplay());
        self::assertQueuedMessageCount(0, 'async');
    }

    public function testValidateS3ConnectionOfAMissingDestination(): void
    {
        $result = self::runCommand('vanguard:validate-s3-connection', ['id' => 14564563]);

        $this->assertCommandFailed($result);
        self::assertStringContainsString('The backup destination does not exist.', $result->getDisplay());
    }

    public function testValidateS3ConnectionOfANonS3Destination(): void
    {
        $result = self::runCommand('vanguard:validate-s3-connection', ['id' => $this->sftpDestination()->getId()]);

        $this->assertCommandFailed($result);
        self::assertStringContainsString('Backup destination is not an S3 connection.', $result->getDisplay());
    }

    public function testValidateS3ConnectionFailure(): void
    {
        $destination = BackupDestinationFactory::createOne(['type' => BackupDestination::TYPE_CUSTOM_S3, 'customS3Endpoint' => 'http://127.0.0.1:1', 'pathStyleEndpoint' => true]);

        $result = self::runCommand('vanguard:validate-s3-connection', ['id' => $destination->getId()]);

        $this->assertCommandFailed($result);
        self::assertStringContainsString('Connection failed.', $result->getDisplay());
        self::assertSame(BackupDestination::STATUS_UNREACHABLE, BackupDestinationFactory::find($destination->getId())->getStatus());
    }

    private function sftpDestination(): BackupDestination
    {
        return BackupDestinationFactory::createOne(['type' => BackupDestination::TYPE_SFTP, 'sftpHost' => 'sftp.example.com', 'sftpUsername' => 'backup', 'sftpPath' => '/backups']);
    }
}
