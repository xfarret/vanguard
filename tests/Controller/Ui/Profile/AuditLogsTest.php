<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Journal d'audit du profil (AuditLogsTest de Laravel, plus le comportement de AuditLogPage).
 */
final class AuditLogsTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/audit-logs');

        self::assertResponseRedirects('/login');
    }

    public function testAUserWithoutLogsSeesThatThereAreNone(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/audit-logs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'You don\'t have any audit logs yet!');
    }

    public function testThePageListsTheLogsOfTheUserOnly(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['timezone' => 'Europe/Paris']);
        $this->log($user, 'BackupTask Created', '2024-03-01 23:30:00');
        $this->log(UserFactory::createOne(), 'Tag Deleted', '2024-03-01 10:00:00');
        $client->loginUser($user);

        $client->request('GET', '/profile/audit-logs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'BackupTask Created');
        self::assertSelectorTextContains('body', 'March 2, 2024');
        self::assertSelectorTextNotContains('body', 'Tag Deleted');
    }

    public function testTheSearchFiltersByMessageAndByDay(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $this->log($user, 'BackupTask Created', '2024-03-01 10:00:00');
        $this->log($user, 'Tag Deleted', '2024-03-02 10:00:00');

        $component = $this->createLiveComponent('Profile:AuditLogTable', client: $client)->actingAs($user);

        $html = (string) $component->set('search', 'tag')->render();
        self::assertStringContainsString('Tag Deleted', $html);
        self::assertStringNotContainsString('BackupTask Created', $html);

        $html = (string) $component->set('search', 'created:2024-03-01')->render();
        self::assertStringContainsString('BackupTask Created', $html);
        self::assertStringNotContainsString('Tag Deleted', $html);

        $html = (string) $component->set('search', 'nothing')->render();
        self::assertStringContainsString('No audit logs found matching your criteria.', $html);
    }

    public function testTheDetailsHideTechnicalAndEncryptedFields(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $log = $this->log($user, 'BackupDestination Updated', '2024-03-01 10:00:00', ['id' => 4, 'class' => 'App\\Models\\BackupDestination', 'label' => 'S3', 's3_secret_key' => 'hidden-value', 'notes' => '', 'old' => ['label' => 'Old']], '203.0.113.9');

        $component = $this->createLiveComponent('Profile:AuditLogTable', client: $client)->actingAs($user);
        $html = (string) $component->call('selectLog', ['id' => $log->getId()])->render();

        self::assertStringContainsString('Audit Log Details', $html);
        self::assertStringContainsString('203.0.113.9', $html);
        self::assertStringContainsString('[encrypted]', $html);
        self::assertStringNotContainsString('hidden-value', $html);
        self::assertStringNotContainsString('App\\Models\\BackupDestination', $html);
        self::assertStringContainsString('&quot;label&quot;: &quot;Old&quot;', $html);
    }

    public function testTheDetailsOfAnotherUserAreNotShown(): void
    {
        $client = self::createClient();
        $log = $this->log(UserFactory::createOne(), 'Tag Deleted', '2024-03-01 10:00:00', [], '198.51.100.7');

        $component = $this->createLiveComponent('Profile:AuditLogTable', client: $client)->actingAs(UserFactory::createOne());
        $html = (string) $component->call('selectLog', ['id' => $log->getId()])->render();

        self::assertStringNotContainsString('198.51.100.7', $html);
    }

    public function testTheLogsCanBeExportedAsCsvAndJson(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['name' => 'Ada', 'timezone' => 'Europe/Paris']);
        $this->log($user, 'BackupTask Created', '2024-03-01 10:00:00');
        $this->log($user, 'Tag Deleted', '2024-03-02 10:00:00');
        $client->loginUser($user);

        $client->request('GET', '/profile/audit-logs/export?format=csv&search=tag');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=audit_logs.csv');
        self::assertSame("Action,User,Date\n\"Tag Deleted\",Ada,\"2024-03-02 11:00:00\"\n", $client->getInternalResponse()->getContent());

        $client->request('GET', '/profile/audit-logs/export?format=json');
        $json = $client->getResponse()->getContent();

        self::assertIsString($json);
        self::assertSame([
            ['action' => 'Tag Deleted', 'user' => 'Ada', 'date' => '2024-03-02 11:00:00'],
            ['action' => 'BackupTask Created', 'user' => 'Ada', 'date' => '2024-03-01 11:00:00'],
        ], json_decode($json, true));

        $client->request('GET', '/profile/audit-logs/export?format=xml');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function log(User $user, string $message, string $createdAt, array $context = [], ?string $ip = null): AuditLog
    {
        $log = new AuditLog()
            ->setMessage($message)
            ->setContext(json_encode($context, \JSON_THROW_ON_ERROR))
            ->setUserId($user->getId())
            ->setIpAddress($ip)
            ->setCreatedAt(new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC')));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($log);
        $entityManager->flush();

        return $log;
    }
}
