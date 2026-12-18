<?php

declare(strict_types=1);

namespace App\Tests\Integration\Notification;

use App\BackupEngine\Model\BackupResult;
use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\NotificationStream;
use App\Message\SendBackupTaskNotification;
use App\Notification\BackupTaskNotifier;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * BackupTask::sendNotifications() et le mail d'échec de Laravel.
 */
final class BackupTaskNotifierTest extends KernelTestCase
{
    use Factories;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    public function testAFailedBackupSendsTheFailureMailToTheOwner(): void
    {
        $task = BackupTaskFactory::createOne(['label' => 'Nightly', 'user' => UserFactory::new(['name' => 'John Doe', 'email' => 'john@example.com'])]);

        $this->notifier()->backupFinished($this->log($task, false), $this->backupResult(false, 'Connection refused by the remote server after three attempts'));

        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailSubjectContains($email, 'Backup task failed');
        self::assertEmailAddressContains($email, 'To', 'john@example.com');
        self::assertEmailAddressContains($email, 'From', 'hello@example.com');
        self::assertEmailHtmlBodyContains($email, 'Hey John,');
        self::assertEmailHtmlBodyContains($email, 'Your backup task "Nightly" has failed.');
        // Str::limit($errorMessage, 50) dans Laravel
        self::assertEmailHtmlBodyContains($email, 'Connection refused by the remote server after thre...');
        self::assertEmailHtmlBodyContains($email, 'http://localhost/backup-tasks');
    }

    public function testTheEmailStreamFollowsTheLanguageOfTheTaskOwner(): void
    {
        $task = BackupTaskFactory::createOne(['label' => 'Nightly', 'user' => UserFactory::new(['language' => 'fr', 'languageForInterface' => false])]);
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_EMAIL, 'alerts@example.com', onSuccess: true, user: $task->getUser()));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier()->backupFinished($this->log($task, true), $this->backupResult(true));

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'alerts@example.com');
        self::assertEmailSubjectContains($email, 'Tâche de sauvegarde terminée');
        self::assertEmailHtmlBodyContains($email, 'Statut de la tâche : réussite');
    }

    public function testASuccessfulBackupSendsNoFailureMail(): void
    {
        $task = BackupTaskFactory::createOne();

        $this->notifier()->backupFinished($this->log($task, true), $this->backupResult(true));

        self::assertQueuedEmailCount(0);
    }

    public function testEachStreamTypeIsNotified(): void
    {
        $task = BackupTaskFactory::createOne(['label' => 'Nightly']);
        $user = $task->getUser();
        foreach ([NotificationStream::TYPE_DISCORD, NotificationStream::TYPE_SLACK, NotificationStream::TYPE_TEAMS, NotificationStream::TYPE_PUSHOVER, NotificationStream::TYPE_TELEGRAM] as $type) {
            $task->addNotificationStream($this->stream($type, 'value', onSuccess: true, user: $user));
        }
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_EMAIL, 'alerts@example.com', onSuccess: true, user: $user));
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $log = $this->log($task, true);

        $this->notifier()->backupFinished($log, $this->backupResult(true));

        self::assertQueuedMessageCount(5, 'async', SendBackupTaskNotification::class);
        foreach (self::getQueuedMessages('async') as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof SendBackupTaskNotification) {
                self::assertSame($log->getId(), $message->backupTaskLogId);
            }
        }
        self::assertQueuedEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', 'alerts@example.com');
        self::assertEmailSubjectContains($email, 'Backup task completed');
        self::assertEmailHtmlBodyContains($email, 'Nightly');
        self::assertEmailHtmlBodyContains($email, 'Task Status: Successful');
    }

    public function testTheOutputMailOfAFailedBackup(): void
    {
        $task = BackupTaskFactory::createOne();
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_EMAIL, 'alerts@example.com', onFailure: true, user: $task->getUser()));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier()->backupFinished($this->log($task, false), $this->backupResult(false, 'boom'));

        self::assertQueuedEmailCount(2);
        $email = self::getMailerMessage(1);
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailSubjectContains($email, 'Backup task failed');
        self::assertEmailHtmlBodyContains($email, 'Task Status: Failed');
    }

    public function testStreamsFollowTheirPreferences(): void
    {
        $task = BackupTaskFactory::createOne();
        $user = $task->getUser();
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_SLACK, 'success-only', onSuccess: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_SLACK, 'failure-only', onFailure: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_SLACK, 'disabled', user: $user));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier()->backupFinished($this->log($task, false), $this->backupResult(false, 'boom'));

        self::assertQueuedMessageCount(1, 'async', SendBackupTaskNotification::class);
    }

    public function testASuccessfulBackupNotifiesTheStreamsThatWantSuccesses(): void
    {
        $task = BackupTaskFactory::createOne();
        $user = $task->getUser();
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_DISCORD, 'success-only', onSuccess: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_SLACK, 'failure-only', onFailure: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_EMAIL, 'alerts@example.com', onSuccess: true, onFailure: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_DISCORD, 'never', user: $user));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier()->backupFinished($this->log($task, true), $this->backupResult(true));

        self::assertQueuedMessageCount(1, 'async', SendBackupTaskNotification::class);
        self::assertQueuedEmailCount(1);
    }

    public function testEachStreamOfTheSameTypeIsNotified(): void
    {
        $task = BackupTaskFactory::createOne();
        $user = $task->getUser();
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_DISCORD, 'first', onSuccess: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_DISCORD, 'second', onSuccess: true, onFailure: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_SLACK, 'success', onSuccess: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_SLACK, 'failure', onFailure: true, user: $user));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier()->backupFinished($this->log($task, true), $this->backupResult(true));

        self::assertQueuedMessageCount(3, 'async', SendBackupTaskNotification::class);
    }

    public function testATaskWithoutStreamsSendsNothing(): void
    {
        $task = BackupTaskFactory::createOne();

        $this->notifier()->backupFinished($this->log($task, true), $this->backupResult(true));

        self::assertQueuedMessageCount(0, 'async', SendBackupTaskNotification::class);
        self::assertQueuedEmailCount(0);
    }

    public function testShouldNotifyFollowsTheOutcomeOfTheBackup(): void
    {
        $successOnly = $this->stream(NotificationStream::TYPE_DISCORD, 'success-only', onSuccess: true);
        $failureOnly = $this->stream(NotificationStream::TYPE_DISCORD, 'failure-only', onFailure: true);

        self::assertTrue(BackupTaskNotifier::shouldNotify($successOnly, true));
        self::assertFalse(BackupTaskNotifier::shouldNotify($successOnly, false));
        self::assertFalse(BackupTaskNotifier::shouldNotify($failureOnly, true));
        self::assertTrue(BackupTaskNotifier::shouldNotify($failureOnly, false));
    }

    public function testNothingIsSentToAStreamWhileItsOwnerIsInQuietMode(): void
    {
        $user = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('+1 day')]);
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_DISCORD, 'value', onSuccess: true, onFailure: true, user: $user));
        $task->addNotificationStream($this->stream(NotificationStream::TYPE_EMAIL, 'alerts@example.com', onSuccess: true, onFailure: true, user: $user));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->notifier()->backupFinished($this->log($task, true), $this->backupResult(true));

        self::assertQueuedMessageCount(0, 'async', SendBackupTaskNotification::class);
        self::assertQueuedEmailCount(0);
    }

    public function testTheNotificationMessageIsHandledByTheSender(): void
    {
        $stream = $this->stream(NotificationStream::TYPE_DISCORD, 'not a webhook URL', onSuccess: true);
        $log = BackupTaskLogFactory::createOne();
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new SendBackupTaskNotification((int) $log->getId(), (int) $stream->getId()));

        // L'URL est refusée par le sender : le message passe par le handler, est rejoué,
        // puis l'échec est rendu.
        $this->expectException(HandlerFailedException::class);
        $this->expectExceptionMessageIsOrContains('Invalid Discord webhook URL.');
        self::consumeQueuedMessages('async');
    }

    public function testANotificationForADeletedStreamIsSkipped(): void
    {
        $log = BackupTaskLogFactory::createOne();
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new SendBackupTaskNotification((int) $log->getId(), 999999));

        self::assertSame(1, self::consumeQueuedMessages('async'));
    }

    private function notifier(): BackupTaskNotifier
    {
        return self::getContainer()->get(BackupTaskNotifier::class);
    }

    private function log(BackupTask $task, bool $successful): BackupTaskLog
    {
        return BackupTaskLogFactory::createOne(['backupTask' => $task, 'successfulAt' => $successful ? new \DateTimeImmutable() : null]);
    }

    private function backupResult(bool $successful, string $error = ''): BackupResult
    {
        return new BackupResult($successful, '', 1.0, error: $successful ? null : new \RuntimeException($error));
    }

    private function stream(string $type, string $value, bool $onSuccess = false, bool $onFailure = false, ?\App\Entity\User $user = null): NotificationStream
    {
        $stream = NotificationStreamFactory::createOne(['type' => $type, 'value' => $value] + ($user instanceof \App\Entity\User ? ['user' => $user] : []));
        $stream->setNotificationPreferences($onSuccess, $onFailure);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $stream;
    }
}
