<?php

declare(strict_types=1);

namespace App\Tests\Integration\Audit;

use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Format repris du paquet Laravel motomedialab/simple-laravel-audit.
 */
final class AuditLoggerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testCreationIsLoggedWithoutSecrets(): void
    {
        $task = BackupTaskFactory::createOne(['encryptionPassword' => 'secret']);

        $log = $this->lastLog('BackupTask Created');
        self::assertSame('console', $log['ip_address']);
        self::assertNull($log['user_id']);
        self::assertNull($log['guard']);
        $context = json_decode($log['context'], true);
        self::assertSame($task->getId(), $context['id']);
        self::assertSame('App\Models\BackupTask', $context['class']);
        self::assertSame($task->getLabel(), $context['label']);
        self::assertSame($task->getUser()->getId(), $context['user_id']);
        foreach (['encryption_password', 'webhook_token', 'status', 'paused_at', 'created_at', 'updated_at'] as $excluded) {
            self::assertArrayNotHasKey($excluded, $context);
        }
    }

    public function testUserPasswordIsNeverLogged(): void
    {
        UserFactory::createOne();

        self::assertArrayNotHasKey('password', json_decode($this->lastLog('User Created')['context'], true));
    }

    public function testUpdateLogsOldAndNewValues(): void
    {
        $task = BackupTaskFactory::createOne(['label' => 'Avant']);
        $task->setLabel('Après')->setPausedAt(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $context = json_decode($this->lastLog('BackupTask Updated')['context'], true);
        self::assertSame(['label' => 'Avant'], $context['old']);
        self::assertSame(['label' => 'Après'], $context['new']);
    }

    public function testChangingOnlyExcludedColumnsLogsNothing(): void
    {
        $task = BackupTaskFactory::createOne();
        $task->setPausedAt(new \DateTimeImmutable())->setEncryptionPassword('nouveau');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame(0, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM audit_logs WHERE message = 'BackupTask Updated'"));
    }

    public function testDeletionIsLoggedWithTheId(): void
    {
        $task = BackupTaskFactory::createOne();
        $id = $task->getId();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->remove($task);
        $em->flush();

        self::assertSame(['id' => $id, 'class' => 'App\Models\BackupTask'], json_decode($this->lastLog('BackupTask Deleted')['context'], true));
    }

    /**
     * @return array{context: string, ip_address: ?string, user_id: ?int, guard: ?string}
     */
    private function lastLog(string $message): array
    {
        $row = $this->connection()->fetchAssociative('SELECT context, ip_address, user_id, guard FROM audit_logs WHERE message = ? ORDER BY id DESC LIMIT 1', [$message]);
        self::assertIsArray($row, 'Aucune ligne « '.$message.' »');

        /** @var array{context: string, ip_address: ?string, user_id: ?int, guard: ?string} $row */
        return $row;
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
