<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Ssh\KeySshConnector;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use App\Entity\RemoteServer;
use App\Message\CheckRemoteServerConnection;
use App\Message\RemoveRemoteServer;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use App\Twig\Components\RemoteServers\CreateRemoteServerForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/RemoteServers/Livewire et Feature/RemoteServers/Pages de Laravel.
 */
final class RemoteServersTest extends WebTestCase
{
    use BrowserEventsTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    private static bool $reachable = true;

    private string $keyDirectory;

    protected function setUp(): void
    {
        self::$reachable = true;
        $this->keyDirectory = sys_get_temp_dir().'/vanguard-ssh-'.bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($this->keyDirectory.'/key', 'private');
        $filesystem->dumpFile($this->keyDirectory.'/key.pub', "ssh-ed25519 AAAA vanguard\n");
        $_SERVER['SSH_PRIVATE_KEY_PATH'] = $_ENV['SSH_PRIVATE_KEY_PATH'] = $this->keyDirectory.'/key';
    }

    protected function tearDown(): void
    {
        unset($_SERVER['SSH_PRIVATE_KEY_PATH'], $_ENV['SSH_PRIVATE_KEY_PATH']);
        (new Filesystem())->remove($this->keyDirectory);
        parent::tearDown();
    }

    public static function reachable(): bool
    {
        return self::$reachable;
    }

    public function testThePagesAreRenderedForUsers(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user, 'label' => 'Web server', 'connectivityStatus' => RemoteServer::STATUS_ONLINE]);
        BackupTaskFactory::createOne(['user' => $user, 'remoteServer' => $server, 'label' => 'Nightly files']);
        RemoteServerFactory::createOne(['user' => $user, 'label' => 'Going away', 'markedForDeletionAt' => new \DateTimeImmutable()]);
        $client->loginUser($user);

        $client->request('GET', '/remote-servers');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Web server');
        self::assertSelectorTextContains('main', 'Online');
        self::assertSelectorTextContains('main', 'Nightly files');
        self::assertSelectorTextNotContains('main', 'Going away');

        $client->request('GET', '/remote-servers/create');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', "mkdir -p ~/.ssh && echo 'ssh-ed25519 AAAA vanguard' >> ~/.ssh/authorized_keys");

        $client->request('GET', '/remote-servers/edit/'.$server->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Remove Remote Server');
    }

    public function testTheCreatePageAsksForAnSshKey(): void
    {
        (new Filesystem())->remove($this->keyDirectory.'/key.pub');
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/remote-servers/create');

        self::assertSelectorTextContains('main', 'Error! Unable to locate an SSH Key.');
    }

    public function testTheEditPageIsHiddenOnceTheServerIsMarkedForDeletionAndForbiddenToOthers(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $client->loginUser($user);

        $client->request('GET', '/remote-servers/edit/'.RemoteServerFactory::createOne(['user' => $user, 'markedForDeletionAt' => new \DateTimeImmutable()])->getId());
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/remote-servers/edit/'.RemoteServerFactory::createOne()->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testAServerThatCannotBeReachedIsNotAdded(): void
    {
        self::$reachable = false;
        $client = $this->clientWithStubbedSsh();
        $component = $this->createLiveComponent('RemoteServers:CreateRemoteServerForm', client: $client)->actingAs(UserFactory::createOne());

        $component->submitForm(['remote_server' => ['label' => 'Test Server', 'ipAddress' => '127.0.0.1', 'useTunnelSsh' => '1', 'username' => 'test', 'port' => '22']], 'submit');

        $html = $component->render()->toString();
        self::assertStringContainsString('Connection Failed', $html);
        self::assertStringContainsString('SSH Login failed', $html);
        RemoteServerFactory::assert()->empty();
    }

    public function testAServerThatCanBeReachedIsAdded(): void
    {
        $client = $this->clientWithStubbedSsh();
        $user = UserFactory::createOne();
        $component = $this->createLiveComponent('RemoteServers:CreateRemoteServerForm', client: $client)->actingAs($user);

        $component->submitForm(['remote_server' => ['label' => 'Test Server', 'ipAddress' => '127.0.0.1', 'useTunnelSsh' => '1', 'username' => 'test', 'port' => '22', 'databaseUsername' => 'backup_user', 'databasePassword' => 'password']], 'submit');

        self::assertStringContainsString('Connection Successful!', $component->render()->toString());
        $server = RemoteServerFactory::repository()->findOneBy(['label' => 'Test Server']);
        self::assertInstanceOf(RemoteServer::class, $server);
        self::assertSame('127.0.0.1', $server->getIpAddress());
        self::assertSame('test', $server->getUsername());
        self::assertSame('22', $server->getPort());
        self::assertSame($user->getId(), $server->getUser()->getId());
        self::assertSame(RemoteServer::STATUS_ONLINE, $server->getConnectivityStatus());
        self::assertSame('backup_user', $server->getDatabaseUsername());
        self::assertSame('password', $server->getDatabasePassword());
        self::assertNotNull($server->getLastConnectedAt());
    }

    public function testWithoutTheTunnelTheConnectionIsNotTested(): void
    {
        self::$reachable = false;
        $client = $this->clientWithStubbedSsh();
        $component = $this->createLiveComponent('RemoteServers:CreateRemoteServerForm', client: $client)->actingAs(UserFactory::createOne());

        $component->submitForm(['remote_server' => ['label' => 'Database server', 'ipAddress' => '10.0.0.5', 'databaseUsername' => '']], 'submit');

        RemoteServerFactory::assert()->exists(['label' => 'Database server', 'port' => '22', 'username' => '', 'databaseUsername' => null]);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function provideInvalidServers(): iterable
    {
        yield 'libellé et hôte vides' => [[], 'Please enter a label for this remote server.'];
        yield 'hôte vide' => [['label' => 'Test'], 'Please enter the IP address of your remote server.'];
        yield 'utilisateur avec le tunnel' => [['label' => 'Test', 'ipAddress' => '127.0.0.1', 'useTunnelSsh' => '1'], 'Please enter a username for this remote server.'];
        yield 'adresse IP' => [['label' => 'Test', 'ipAddress' => 'not an ip address'], 'The IP address must be a valid IP address.'];
        yield 'port nul' => [['label' => 'Test', 'ipAddress' => '127.0.0.1', 'port' => '0'], 'The port number you have entered is invalid.'];
        yield 'port trop grand' => [['label' => 'Test', 'ipAddress' => '127.0.0.1', 'port' => '65536'], 'The port number you have entered is invalid.'];
        yield 'utilisateur de la base' => [['label' => 'Test', 'ipAddress' => '127.0.0.1', 'databaseUsername' => 'root; rm -rf /'], 'The database username may only contain letters, numbers, dots, dashes, underscores and @.'];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('provideInvalidServers')]
    public function testInvalidServersAreRefused(array $values, string $message): void
    {
        $client = $this->clientWithStubbedSsh();
        $component = $this->createLiveComponent('RemoteServers:CreateRemoteServerForm', client: $client)->actingAs(UserFactory::createOne());

        $this->expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['remote_server' => $values], 'submit'), $message);
        RemoteServerFactory::assert()->empty();
    }

    public function testIpAddressesMustBeUnique(): void
    {
        $client = $this->clientWithStubbedSsh();
        $existing = RemoteServerFactory::createOne();
        $component = $this->createLiveComponent('RemoteServers:CreateRemoteServerForm', client: $client)->actingAs(UserFactory::createOne());

        $this->expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['remote_server' => ['label' => 'Test', 'ipAddress' => $existing->getIpAddress()]], 'submit'), 'This remote server has already been added.');
    }

    public function testAServerManagementProviderSetsTheUsername(): void
    {
        $client = $this->clientWithStubbedSsh();
        $component = $this->createLiveComponent('RemoteServers:CreateRemoteServerForm', client: $client)->actingAs(UserFactory::createOne());

        $component->call('usingServerProvider', ['provider' => 'ploi']);

        $form = $component->component();
        self::assertInstanceOf(CreateRemoteServerForm::class, $form);
        self::assertSame('ploi', $form->formValues['username']);
        self::assertSame('22', $form->formValues['port']);
        self::assertSame(['type' => 'success', 'message' => 'The username has been updated to "ploi".'], self::dispatchedToast($component->render()));
    }

    public function testTheOwnerCanUpdateTheServer(): void
    {
        $client = $this->clientWithStubbedSsh();
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user, 'databasePassword' => 'old-password', 'databaseUsername' => 'old_user']);

        $this->createLiveComponent('RemoteServers:UpdateRemoteServerForm', ['server' => $server], $client)->actingAs($user)
            ->submitForm(['remote_server' => ['label' => 'Updated', 'ipAddress' => '10.0.0.9', 'username' => 'deploy', 'port' => '2222', 'databaseUsername' => '', 'databasePassword' => '']], 'submit');

        self::assertResponseRedirects('/remote-servers');
        RemoteServerFactory::assert()->exists(['id' => $server->getId(), 'label' => 'Updated', 'ipAddress' => '10.0.0.9', 'username' => 'deploy', 'port' => '2222', 'databaseUsername' => null]);
        self::assertSame('old-password', RemoteServerFactory::repository()->find($server->getId())?->getDatabasePassword());
    }

    public function testUpdatingRequiresTheUsernameAndPort(): void
    {
        $client = $this->clientWithStubbedSsh();
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user]);
        $component = $this->createLiveComponent('RemoteServers:UpdateRemoteServerForm', ['server' => $server], $client)->actingAs($user);

        $this->expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['remote_server' => ['username' => '']], 'submit'), 'Please enter a username for this remote server.');
    }

    public function testAnotherUserCannotUpdateTheServer(): void
    {
        $client = $this->clientWithStubbedSsh();
        $server = RemoteServerFactory::createOne(['label' => 'Original']);
        $component = $this->createLiveComponent('RemoteServers:UpdateRemoteServerForm', ['server' => $server], $client)->actingAs(UserFactory::createOne());

        try {
            $component->submitForm(['remote_server' => ['label' => 'Hacked']], 'submit');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            RemoteServerFactory::assert()->exists(['id' => $server->getId(), 'label' => 'Original']);
        }
    }

    public function testTheOwnerCanRemoveTheServer(): void
    {
        $client = $this->clientWithStubbedSsh();
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user]);

        $this->createLiveComponent('RemoteServers:DeleteRemoteServerForm', ['server' => $server], $client)->actingAs($user)->call('delete');

        self::assertResponseRedirects('/remote-servers');
        self::assertNotNull(RemoteServerFactory::repository()->find($server->getId())?->getMarkedForDeletionAt());
        self::assertQueuedMessageCount(1, 'async', RemoveRemoteServer::class);
    }

    public function testAnotherUserCannotRemoveTheServer(): void
    {
        $client = $this->clientWithStubbedSsh();
        $server = RemoteServerFactory::createOne();
        $component = $this->createLiveComponent('RemoteServers:DeleteRemoteServerForm', ['server' => $server], $client)->actingAs(UserFactory::createOne());

        try {
            $component->call('delete');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
            self::assertNull(RemoteServerFactory::repository()->find($server->getId())?->getMarkedForDeletionAt());
        }
    }

    public function testTheConnectionCanBeChecked(): void
    {
        $client = $this->clientWithStubbedSsh();
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user, 'connectivityStatus' => RemoteServer::STATUS_ONLINE]);

        $component = $this->createLiveComponent('RemoteServers:ServerRow', ['server' => $server], $client)->actingAs($user);
        $component->call('checkConnection');

        self::assertSame(['type' => 'info', 'message' => 'Performing a connectivity check.'], self::dispatchedToast($component->render()));
        self::assertStringContainsString('Checking Connection', $component->render()->toString());
        self::assertQueuedMessageCount(1, 'async', CheckRemoteServerConnection::class);
    }

    public function testAStatusChangeShowsAToast(): void
    {
        $client = $this->clientWithStubbedSsh();
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user, 'connectivityStatus' => RemoteServer::STATUS_OFFLINE]);

        $component = $this->createLiveComponent('RemoteServers:ServerRow', ['server' => $server], $client)->actingAs($user);
        $component->call('statusChanged');

        self::assertSame(['type' => 'error', 'message' => 'The connection to the remote server could not be established.'], self::dispatchedToast($component->render()));
    }

    private function clientWithStubbedSsh(): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(KeySshConnector::class, new class () implements SshConnector {
            public function connect(string $host, int $port, string $username, int $timeout): SftpClient
            {
                if (!RemoteServersTest::reachable()) {
                    throw new SshConnectionException('SSH Login failed: refused');
                }

                return new FakeSftpClient();
            }
        });

        return $client;
    }

    private function expectValidationError(callable $submit, string $message): void
    {
        try {
            $submit();
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }
}
