<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use App\Entity\ApiUsage;
use App\Entity\PersonalAccessToken;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\PersonalAccessTokenFactory;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * GET /api/user et GET /api/ssh-key : Profile/Api/UserAPITest et
 * Other/Api/ViewPublicSSHKeyTest de Laravel.
 */
final class AccountApiTest extends WebTestCase
{
    use ApiTestTrait;
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private ?string $keyDirectory = null;

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['SSH_PRIVATE_KEY_PATH'], $_ENV['SSH_PRIVATE_KEY_PATH']);
        if (null !== $this->keyDirectory) {
            new Filesystem()->remove($this->keyDirectory);
        }
    }

    public function testUnauthenticatedUserCannotAccessUserInformation(): void
    {
        $client = self::apiClient();

        $client->request('GET', '/api/user');

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['message' => 'Unauthenticated.'], self::json($client));
    }

    public function testUserResourceContainsTheAccountAndItsCounts(): void
    {
        self::mockTime('2026-03-15 10:00:00');
        $client = self::apiClient();
        $user = self::actingAs($client, UserFactory::createOne([
            'name' => 'John Doe',
            'email' => 'John@Example.com',
            'timezone' => 'Europe/Paris',
            'language' => 'fr',
        ]), []);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        BackupTaskFactory::createOne(['user' => $user, 'status' => 'running']);
        $today = BackupTaskLogFactory::createOne(['backupTask' => $task, 'finishedAt' => new \DateTimeImmutable()]);
        $yesterday = BackupTaskLogFactory::createOne(['backupTask' => $task]);
        // 00:30 le 15 mars à Paris, puis 23:30 le 14 mars : seul le premier est « aujourd'hui ».
        $connection = self::getContainer()->get(Connection::class);
        $connection->update('backup_task_logs', ['created_at' => '2026-03-14 23:30:00'], ['id' => $today->getId()]);
        $connection->update('backup_task_logs', ['created_at' => '2026-03-14 22:30:00'], ['id' => $yesterday->getId()]);
        BackupDestinationFactory::createOne(['user' => $user]);
        TagFactory::createOne(['user' => $user]);

        $client->request('GET', '/api/user');

        self::assertResponseIsSuccessful();
        self::assertSame(['data' => [
            'id' => $user->getId(),
            'personal_info' => [
                'name' => 'John Doe',
                'first_name' => 'John',
                'last_name' => 'Doe',
                'email' => 'John@Example.com',
                'avatar_url' => 'https://www.gravatar.com/avatar/'.md5('john@example.com').'?s=200',
            ],
            'account_settings' => ['timezone' => 'Europe/Paris', 'language' => 'fr', 'is_admin' => false, 'weekly_summary_enabled' => false],
            'backup_tasks' => ['total' => 2, 'active' => 1, 'logs' => ['total' => 1, 'today' => 1]],
            'related_entities' => ['remote_servers' => 0, 'backup_destinations' => 1, 'tags' => 1, 'notification_streams' => 0],
            'timestamps' => ['account_created' => $user->getCreatedAt()?->format(\DateTimeInterface::ATOM)],
        ]], self::json($client));
    }

    public function testUserCanViewThePublicSshKeyWithTheCreateRemoteServersAbility(): void
    {
        $this->useKeyFiles(true);
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-remote-servers']);

        $client->request('GET', '/api/ssh-key');

        self::assertResponseIsSuccessful();
        self::assertSame(['public_key' => "ssh-ed25519 AAAA vanguard\n"], self::json($client));
    }

    public function testViewingTheSshKeyRequiresTheCreateRemoteServersAbility(): void
    {
        $this->useKeyFiles(true);
        $client = self::apiClient();
        self::actingAs($client, abilities: ['view-remote-servers']);

        $client->request('GET', '/api/ssh-key');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAMissingSshKeyReturns404(): void
    {
        $this->useKeyFiles(false);
        $client = self::apiClient();
        self::actingAs($client, abilities: ['create-remote-servers']);

        $client->request('GET', '/api/ssh-key');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(['message' => 'Please generate SSH keys first.'], self::json($client));
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $client = self::apiClient();
        $user = UserFactory::createOne();
        $plainText = self::createToken($user);
        $token = PersonalAccessTokenFactory::repository()->find((int) explode('|', $plainText)[0]);
        self::assertInstanceOf(PersonalAccessToken::class, $token);
        $token->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', '/api/user', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$plainText]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testATokenWithAWrongSecretIsRefused(): void
    {
        $client = self::apiClient();
        $plainText = self::createToken(UserFactory::createOne());

        $client->request('GET', '/api/user', server: ['HTTP_AUTHORIZATION' => 'Bearer '.explode('|', $plainText)[0].'|wrong']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testATokenWithoutItsIdentifierIsAccepted(): void
    {
        $client = self::apiClient();
        $user = UserFactory::createOne();
        $secret = explode('|', self::createToken($user))[1];

        $client->request('GET', '/api/user', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$secret]);

        self::assertResponseIsSuccessful();
        $token = PersonalAccessTokenFactory::repository()->findOneBy(['tokenableId' => $user->getId()]);
        self::assertNotNull($token?->getLastUsedAt());
    }

    public function testEachRequestIsRecordedInTheApiUsages(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['view-backup-tasks']);

        $client->request('GET', '/api/backup-tasks');
        $client->request('GET', '/api/tags');
        $client->request('GET', '/api/unknown');

        $usages = self::getContainer()->get('doctrine')->getRepository(ApiUsage::class)->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $usages);
        self::assertSame([$user->getId(), 'api/backup-tasks', 'GET', 200], [$usages[0]->getUser()->getId(), $usages[0]->getEndpoint(), $usages[0]->getMethod(), $usages[0]->getResponseStatus()]);
        self::assertSame(['api/tags', 403], [$usages[1]->getEndpoint(), $usages[1]->getResponseStatus()]);
        self::assertGreaterThanOrEqual(0, $usages[0]->getResponseTimeMs());
    }

    public function testRequestsWithoutAUserAreNotRecorded(): void
    {
        $client = self::apiClient();

        $client->request('GET', '/api/backup-tasks');

        self::assertSame([], self::getContainer()->get('doctrine')->getRepository(ApiUsage::class)->findAll());
    }

    public function testPaginationFollowsTheLaravelFormat(): void
    {
        $client = self::apiClient();
        $user = self::actingAs($client, abilities: ['manage-tags']);
        TagFactory::createMany(25, ['user' => $user]);

        $client->request('GET', '/api/tags?page=2&per_page=10');

        self::assertResponseIsSuccessful();
        $json = self::json($client);
        self::assertCount(10, $json['data']);
        $path = 'http://localhost/api/tags';
        self::assertSame(['first' => $path.'?page=1', 'last' => $path.'?page=3', 'prev' => $path.'?page=1', 'next' => $path.'?page=3'], $json['links']);
        self::assertSame([
            'current_page' => 2,
            'from' => 11,
            'last_page' => 3,
            'links' => [
                ['url' => $path.'?page=1', 'label' => '&laquo; Previous', 'page' => 1, 'active' => false],
                ['url' => $path.'?page=1', 'label' => '1', 'page' => 1, 'active' => false],
                ['url' => $path.'?page=2', 'label' => '2', 'page' => 2, 'active' => true],
                ['url' => $path.'?page=3', 'label' => '3', 'page' => 3, 'active' => false],
                ['url' => $path.'?page=3', 'label' => 'Next &raquo;', 'page' => 3, 'active' => false],
            ],
            'path' => $path,
            'per_page' => 10,
            'to' => 20,
            'total' => 25,
        ], $json['meta']);
    }

    private function useKeyFiles(bool $exist): void
    {
        $this->keyDirectory = sys_get_temp_dir().'/vanguard-ssh-'.bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->mkdir($this->keyDirectory);
        $path = $this->keyDirectory.'/key';
        if ($exist) {
            $filesystem->dumpFile($path, 'private');
            $filesystem->dumpFile($path.'.pub', "ssh-ed25519 AAAA vanguard\n");
        }
        $_SERVER['SSH_PRIVATE_KEY_PATH'] = $_ENV['SSH_PRIVATE_KEY_PATH'] = $path;
    }
}
