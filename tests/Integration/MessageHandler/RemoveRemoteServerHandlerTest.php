<?php

declare(strict_types=1);

namespace App\Tests\Integration\MessageHandler;

use App\BackupEngine\ConnectionChecker;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Mail\EmailFactory;
use App\Message\RemoveRemoteServer;
use App\MessageHandler\RemoveRemoteServerHandler;
use App\Manager\RemoteServerManager;
use App\Repository\RemoteServerRepository;
use App\Service\RemoteServerService;
use App\Service\VanguardService;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * RemoveSSHKeyService et RemoveServerJob de Laravel.
 */
final class RemoveRemoteServerHandlerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const string PUBLIC_KEY = 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQAB+abc/def== vanguard';

    /**
     * Chemin de la clé privée : la clé publique est à côté, avec l'extension .pub.
     */
    private string $keyPath;

    private FakeSftpClient $sftp;

    private bool $connectionRefused = false;

    protected function setUp(): void
    {
        $this->keyPath = (string) tempnam(sys_get_temp_dir(), 'vanguard-key');
        file_put_contents($this->keyPath.'.pub', self::PUBLIC_KEY."\n");
        $this->sftp = new FakeSftpClient();
    }

    protected function tearDown(): void
    {
        @unlink($this->keyPath);
        @unlink($this->keyPath.'.pub');
        parent::tearDown();
    }

    public function testItRemovesTheKeyThenTheServer(): void
    {
        $server = RemoteServerFactory::createOne(['label' => 'Web server', 'user' => UserFactory::new(['name' => 'John Doe'])]);
        BackupTaskFactory::createOne(['remoteServer' => $server]);
        $serverId = (int) $server->getId();
        $this->sftp->files['.ssh/authorized_keys'] = "ssh-ed25519 AAAAother me\n".self::PUBLIC_KEY."\n";

        $this->handler()(new RemoveRemoteServer($serverId));

        self::assertSame("ssh-ed25519 AAAAother me\n", $this->sftp->files['.ssh/authorized_keys']);
        $email = $this->sentEmail();
        self::assertEmailSubjectContains($email, 'Notice of SSH Key Removal');
        self::assertEmailHtmlBodyContains($email, 'Web server - Successfully Removed Key');
        self::assertEmailHtmlBodyContains($email, 'Hey, John!');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertNull(self::getContainer()->get(RemoteServerRepository::class)->find($serverId));
    }

    public function testAKeyAlreadyRemovedCountsAsASuccess(): void
    {
        $server = RemoteServerFactory::createOne();
        $this->sftp->files['.ssh/authorized_keys'] = "ssh-ed25519 AAAAother me\n";

        $this->handler()(new RemoveRemoteServer((int) $server->getId()));

        self::assertEmailSubjectContains($this->sentEmail(), 'Notice of SSH Key Removal');
    }

    public function testAConnectionFailureSendsTheFailureMailAndStillRemovesTheServer(): void
    {
        $this->connectionRefused = true;
        $server = RemoteServerFactory::createOne(['label' => 'Web server']);
        $serverId = (int) $server->getId();

        $this->handler()(new RemoveRemoteServer($serverId));

        $email = $this->sentEmail();
        self::assertEmailSubjectContains($email, 'Failed to Remove SSH Key');
        self::assertEmailHtmlBodyContains($email, 'Web server - Failed to Remove Key');
        self::assertEmailHtmlBodyContains($email, 'SSH Login failed: refused');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertNull(self::getContainer()->get(RemoteServerRepository::class)->find($serverId));
    }

    public function testADeletedServerIsIgnored(): void
    {
        $this->handler()(new RemoveRemoteServer(999999));

        self::assertQueuedEmailCount(0);
    }

    /**
     * @internal appelée par le faux connecteur
     */
    public function connect(): SftpClient
    {
        if ($this->connectionRefused) {
            throw new SshConnectionException('SSH Login failed: refused');
        }

        return $this->sftp;
    }

    private function handler(): RemoveRemoteServerHandler
    {
        $connector = new readonly class ($this) implements SshConnector {
            public function __construct(private RemoveRemoteServerHandlerTest $test)
            {
            }

            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                return $this->test->connect();
            }
        };
        $container = self::getContainer();

        $remoteServerManager = $container->get(RemoteServerManager::class);

        return new RemoveRemoteServerHandler($remoteServerManager, new RemoteServerService(
            $remoteServerManager,
            $container->get(ConnectionChecker::class),
            new VanguardService($this->keyPath, '', '', '', false, new MockClock()),
            $connector,
            new RemoteCommands(new NullLogger()),
            $container->get(MailerInterface::class),
            $container->get(EmailFactory::class),
            $container->get(MessageBusInterface::class),
            new MockClock(),
            new NullLogger(),
        ));
    }

    private function sentEmail(): Email
    {
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
