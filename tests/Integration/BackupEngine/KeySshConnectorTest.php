<?php

declare(strict_types=1);

namespace App\Tests\Integration\BackupEngine;

use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Ssh\KeySshConnector;
use PHPUnit\Framework\TestCase;

/**
 * Tests Laravel : SftpConnectionTest (connexion par la clé de Vanguard).
 */
final class KeySshConnectorTest extends TestCase
{
    public function testItLogsInWithTheVanguardKey(): void
    {
        DockerServices::skipUnlessAvailable($this);

        $sftp = DockerServices::connector()->connect(DockerServices::HOST, DockerServices::SFTP_PORT, 'vanguard', 10);

        self::assertTrue($sftp->isConnected());
        self::assertIsArray($sftp->stat('/upload'));
    }

    public function testItThrowsWhenTheLoginIsRefused(): void
    {
        DockerServices::skipUnlessAvailable($this);

        $this->expectException(SshConnectionException::class);
        $this->expectExceptionMessageIsOrContains('SSH Login failed');
        DockerServices::connector()->connect(DockerServices::HOST, DockerServices::TARGET_PORT, 'inconnu', 10);
    }

    public function testItThrowsWhenTheServerCannotBeReached(): void
    {
        DockerServices::skipUnlessAvailable($this);

        $this->expectException(SshConnectionException::class);
        $this->expectExceptionMessageIsOrContains('Unable to connect to 127.0.0.1:1');
        DockerServices::connector()->connect(DockerServices::HOST, 1, 'vanguard', 2);
    }

    public function testItNeedsThePassphrase(): void
    {
        $this->expectExceptionMessageIsOrContains('The SSH passphrase is not set in the configuration.');
        new KeySshConnector('/missing/key', '')->connect(DockerServices::HOST, 1, 'vanguard', 1);
    }

    public function testItNeedsThePrivateKey(): void
    {
        $this->expectExceptionMessageIsOrContains('Unable to read SSH private key from: /missing/key');
        new KeySshConnector('/missing/key', 'secret')->connect(DockerServices::HOST, 1, 'vanguard', 1);
    }
}
