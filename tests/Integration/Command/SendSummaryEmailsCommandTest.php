<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\ExecutionResult;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * vanguard:dispatch-summary-emails, SendSummaryBackupTaskEmailsTest et SummaryBackupMailTest
 * de Laravel. La commande part le lundi 14 décembre 2026 : la semaine résumée va du lundi
 * 7 au vendredi 11.
 */
final class SendSummaryEmailsCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        self::mockTime('2026-12-14 07:00:00');
    }

    public function testItSendsTheSummaryOfLastWeek(): void
    {
        $user = $this->optedInUser('John Doe');
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $this->logs($task, '2026-12-07 00:00:00', 2, true);
        $this->logs($task, '2026-12-11 23:59:59', 1, false);
        // hors de la semaine résumée
        $this->logs($task, '2026-12-06 23:59:59', 1, true);
        $this->logs($task, '2026-12-12 00:00:00', 1, true);

        $result = $this->send();

        self::assertStringContainsString('Beginning to gather data to send summary emails.', $result->getDisplay());
        self::assertStringContainsString('Sent summary emails to 1 opted-in users.', $result->getDisplay());
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $user->getEmail());
        self::assertEmailSubjectContains($email, 'Your Backup Performance Recap for Dec 07 - Dec 11, 2026');
        foreach ([
            'Hey John,',
            "Here's a summary of your backup activities from 2026-12-07 to 2026-12-11.",
            'Total Backups: 3',
            'Successful: 2',
            'Failed: 1',
            'Success Rate: 66.7%',
            'Attention needed: A significant number of your backups failed this week.',
            'Action Required',
            'Review Backup Tasks',
            'Thank you for using Vanguard to keep your data safe and secure.',
        ] as $text) {
            self::assertEmailHtmlBodyContains($email, $text);
        }
    }

    public function testAllSuccessfulBackups(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->optedInUser('Jane Doe')]);
        $this->logs($task, '2026-12-08 10:00:00', 10, true);

        $this->send();

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHtmlBodyContains($email, 'Success Rate: 100.0%');
        self::assertEmailHtmlBodyContains($email, 'Great job! Most of your backup tasks were successful.');
        self::assertEmailHtmlBodyContains($email, 'Keep Up the Good Work!');
        self::assertEmailHtmlBodyContains($email, 'View Overview');
        self::assertEmailHtmlBodyNotContains($email, 'Action Required');
    }

    public function testMostlySuccessfulBackups(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->optedInUser('Bob')]);
        $this->logs($task, '2026-12-08 10:00:00', 8, true);
        $this->logs($task, '2026-12-09 10:00:00', 2, false);

        $this->send();

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailHtmlBodyContains($email, 'Success Rate: 80.0%');
        self::assertEmailHtmlBodyContains($email, "Good, but there's room for improvement. Check your failed backups logs.");
    }

    public function testNoOptedInUser(): void
    {
        UserFactory::createOne();

        $result = $this->send();

        self::assertStringContainsString('No users opted in to receive summary emails.', $result->getDisplay());
        self::assertQueuedEmailCount(0);
    }

    public function testNoMailWithoutBackupsDuringTheWeek(): void
    {
        $this->optedInUser('Alice');
        $other = BackupTaskFactory::createOne();
        $this->logs($other, '2026-12-08 10:00:00', 1, true);

        $result = $this->send();

        self::assertStringContainsString('Sent summary emails to 0 opted-in users.', $result->getDisplay());
        self::assertQueuedEmailCount(0);
    }

    public function testEachUserGetsTheirOwnSummary(): void
    {
        $first = BackupTaskFactory::createOne(['user' => $this->optedInUser('First')]);
        $second = BackupTaskFactory::createOne(['user' => $this->optedInUser('Second')]);
        $this->logs($first, '2026-12-08 10:00:00', 3, true);
        $this->logs($second, '2026-12-08 10:00:00', 1, false);

        $result = $this->send();

        self::assertStringContainsString('Sent summary emails to 2 opted-in users.', $result->getDisplay());
        self::assertQueuedEmailCount(2);
    }

    private function send(): ExecutionResult
    {
        $result = self::runCommand('vanguard:dispatch-summary-emails');
        $this->assertCommandIsSuccessful($result);

        return $result;
    }

    private function optedInUser(string $name): User
    {
        return UserFactory::createOne(['name' => $name, 'weeklySummaryOptInAt' => new \DateTimeImmutable('2026-01-01')]);
    }

    private function logs(BackupTask $task, string $createdAt, int $count, bool $successful): void
    {
        BackupTaskLogFactory::new()
            ->instantiateWith(Instantiator::withConstructor()->alwaysForce())
            ->many($count)
            ->create([
                'backupTask' => $task,
                'createdAt' => new \DateTimeImmutable($createdAt),
                'successfulAt' => $successful ? new \DateTimeImmutable($createdAt) : null,
            ]);
    }
}
