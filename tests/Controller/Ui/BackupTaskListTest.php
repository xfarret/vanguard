<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\BackupTask;
use App\Entity\BackupTaskLog;
use App\Entity\User;
use App\Message\RunBackupTask;
use App\Repository\BackupTaskRepository;
use App\Repository\TaggableRepository;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\ScriptFactory;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\BackupTasks\CopyTaskModal;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MessengerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Pages/IndexPageTest et les tests Livewire de la liste des tâches de Laravel
 * (RunTaskButton, TogglePauseButton, CopyTask, ClearLogButton, DeleteBackupTaskLogButton...).
 */
final class BackupTaskListTest extends WebTestCase
{
    use BrowserEventsTrait;
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use MessengerAssertionsTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testThePageIsRenderedForUsers(): void
    {
        $user = UserFactory::createOne();
        $this->client->loginUser($user);

        $this->client->request('GET', '/backup-tasks');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'You don\'t have any backup tasks!');
    }

    public function testThePageIsNotRenderedForGuests(): void
    {
        $this->client->request('GET', '/backup-tasks');
        self::assertResponseRedirects('/login');
    }

    public function testThePageListsTheTasksOfTheUserWithTheirModals(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Nightly files', 'frequency' => 'daily', 'timeToRunAt' => '02:00']);
        BackupTaskFactory::createOne(['label' => 'Someone else']);
        BackupTaskLogFactory::createOne(['backupTask' => $task, 'output' => 'All done', 'finishedAt' => new \DateTimeImmutable(), 'successfulAt' => new \DateTimeImmutable()]);
        $this->client->loginUser($user);

        $this->client->request('GET', '/backup-tasks');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Nightly files');
        self::assertSelectorTextContains('main', 'Daily at 02:00');
        self::assertSelectorTextNotContains('main', 'Someone else');
        self::assertSelectorTextContains('main', 'Previously Executed Backup Tasks');
        self::assertSelectorTextContains('main', 'Clear All Backup Task Logs');
        self::assertSelectorExists('input[value*="/webhooks/backup-tasks/'.$task->getId().'/run?token='.$task->getWebhookToken().'"]');
        self::assertSelectorTextContains('main', 'This webhook has never been triggered.');
    }

    public function testFavouritedTasksComeFirst(): void
    {
        $user = UserFactory::createOne();
        BackupTaskFactory::createOne(['user' => $user, 'label' => 'Older pinned', 'favouritedAt' => new \DateTimeImmutable()]);
        BackupTaskFactory::createOne(['user' => $user, 'label' => 'Newest']);

        $html = $this->table($user)->render()->toString();
        self::assertLessThan(strpos($html, 'Newest'), strpos($html, 'Older pinned'));
    }

    public function testTheTasksAreFilteredBySearchStatusAndTag(): void
    {
        $user = UserFactory::createOne();
        $tagged = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Tagged files']);
        BackupTaskFactory::createOne(['user' => $user, 'label' => 'Running database', 'status' => BackupTask::STATUS_RUNNING]);
        $tag = TagFactory::createOne(['user' => $user, 'label' => 'prod']);
        self::getContainer()->get(TaggableRepository::class)->sync($tagged, [$tag]);

        $table = $this->table($user);
        $table->set('search', 'DATABASE');
        self::assertStringContainsString('Running database', $table->render()->toString());
        self::assertStringNotContainsString('Tagged files', $table->render()->toString());

        $table->set('search', '')->set('status', BackupTask::STATUS_READY);
        self::assertStringContainsString('Tagged files', $table->render()->toString());
        self::assertStringNotContainsString('Running database', $table->render()->toString());

        $table->set('status', '')->set('selectedTag', $tag->getId());
        self::assertStringContainsString('Tagged files', $table->render()->toString());
        self::assertStringNotContainsString('Running database', $table->render()->toString());

        $table->set('search', 'nothing matches');
        self::assertStringContainsString('No backup tasks match your filters!', $table->render()->toString());

        $table->call('resetFilters');
        self::assertSame(['type' => 'info', 'message' => 'Cleared your Backup Tasks filter.'], self::dispatchedToast($table->render()));
        self::assertStringContainsString('Running database', $table->render()->toString());
    }

    public function testATaskIsRun(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);

        $row = $this->row($user, $task)->call('run');

        self::assertSame(BackupTask::STATUS_RUNNING, $this->refreshed($task)->getStatus());
        self::assertQueuedMessageCount(1, 'backups', RunBackupTask::class);
        self::assertSame(['type' => 'success', 'message' => 'Backup task is running.'], self::dispatchedToast($row->render()));
    }

    public function testARunIsRefusedWhenAnotherTaskRunsOnTheServer(): void
    {
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user]);
        BackupTaskFactory::createOne(['user' => $user, 'remoteServer' => $server, 'status' => BackupTask::STATUS_RUNNING]);
        $task = BackupTaskFactory::createOne(['user' => $user, 'remoteServer' => $server]);

        $row = $this->row($user, $task);
        self::assertStringContainsString('Another task is running on the same remote server', $row->render()->toString());
        $row->call('run');

        self::assertSame(BackupTask::STATUS_READY, $this->refreshed($task)->getStatus());
        self::assertQueuedMessageCount(0, 'backups', RunBackupTask::class);
    }

    public function testATaskIsPausedAndResumed(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $row = $this->row($user, $task);

        $row->call('togglePause');
        self::assertTrue($this->refreshed($task)->isPaused());
        self::assertSame(['type' => 'success', 'message' => 'Backup task has been paused.'], self::dispatchedToast($row->render()));

        $row->call('togglePause');
        self::assertFalse($this->refreshed($task)->isPaused());
        self::assertSame(['type' => 'success', 'message' => 'Backup task has been resumed.'], self::dispatchedToast($row->render()));
    }

    public function testThePauseButtonIsRateLimited(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user, 'pausedAt' => new \DateTimeImmutable()]);
        $row = $this->row($user, $task);

        $row->call('togglePause')->call('togglePause')->call('togglePause')->call('togglePause');

        self::assertSame(['type' => 'error', 'message' => 'You are doing this too often.'], self::dispatchedToast($row->render()));
        self::assertFalse($this->refreshed($task)->isPaused());
    }

    public function testATaskIsPinnedAndUnpinned(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $row = $this->row($user, $task);

        $row->call('toggleFavourite');
        self::assertNotNull($this->refreshed($task)->getFavouritedAt());
        self::assertSame(['type' => 'success', 'message' => 'Backup task has been pinned.'], self::dispatchedToast($row->render()));

        $row->call('toggleFavourite');
        self::assertNull($this->refreshed($task)->getFavouritedAt());
        self::assertSame(['type' => 'success', 'message' => 'Backup task has been unpinned.'], self::dispatchedToast($row->render()));
    }

    public function testTheWebhookTokenIsRegenerated(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        $token = $task->getWebhookToken();

        $row = $this->row($user, $task)->call('regenerateWebhookToken');

        self::assertNotSame($token, $this->refreshed($task)->getWebhookToken());
        self::assertSame(['type' => 'success', 'message' => 'The specified webhook token was regenerated.'], self::dispatchedToast($row->render()));
    }

    public function testAnotherUserCannotUseTheButtons(): void
    {
        $task = BackupTaskFactory::createOne();
        $row = $this->row(UserFactory::createOne(), $task);

        $this->expectException(AccessDeniedException::class);
        $row->call('run');
    }

    public function testTheLatestLogAndTheScriptsAreShown(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        self::mockTime('2026-01-14 10:00:00');
        BackupTaskLogFactory::createOne(['backupTask' => $task, 'output' => 'first run']);
        self::mockTime('2026-01-14 11:00:00');
        BackupTaskLogFactory::createOne(['backupTask' => $task, 'output' => 'second run']);
        $script = ScriptFactory::createOne(['user' => $user, 'label' => 'Stop services', 'output' => 'stopped', 'successfulAt' => new \DateTimeImmutable()]);
        $task->addScript($script);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $html = $this->row($user, $task)->render()->toString();
        self::assertStringContainsString('second run', $html);
        self::assertStringNotContainsString('first run', $html);
        self::assertStringContainsString('Stop services', $html);
        self::assertStringContainsString('stopped', $html);
    }

    public function testATaskIsCopiedWithItsTagsAndStreams(): void
    {
        $user = UserFactory::createOne(['timezone' => 'Europe/Paris']);
        $task = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Nightly', 'frequency' => 'daily', 'timeToRunAt' => '00:00']);
        $tag = TagFactory::createOne(['user' => $user]);
        self::getContainer()->get(TaggableRepository::class)->sync($task, [$tag]);
        $stream = NotificationStreamFactory::createOne(['user' => $user]);
        $task->addNotificationStream($stream);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::mockTime('2026-01-14 12:00:00');

        $modal = $this->copyModal($user)->set('taskId', $task->getId());
        self::assertSame('01:00', $this->component($modal)->timeToRun);

        $modal->set('newLabel', 'Copied')->set('frequency', 'weekly')->set('timeToRun', '13:00')->call('copy');

        $copy = self::getContainer()->get(BackupTaskRepository::class)->findOneBy(['label' => 'Copied']);
        self::assertInstanceOf(BackupTask::class, $copy);
        self::assertSame('weekly', $copy->getFrequency());
        self::assertSame('12:00', $copy->getTimeToRunAt());
        self::assertNotSame($task->getWebhookToken(), $copy->getWebhookToken());
        self::assertCount(1, $copy->getNotificationStreams());
        self::assertSame([$tag->getId()], array_map(static fn ($t) => $t->getId(), self::getContainer()->get(TaggableRepository::class)->tagsOf($copy)));
        self::assertSame(['type' => 'success', 'message' => 'The backup task has been copied.'], self::dispatchedToast($modal->render()));
        self::assertNull($this->component($modal)->taskId);
        self::assertSame('00:00', $this->component($modal)->timeToRun);
    }

    public function testACopyWithoutLabelGetsASuffixAndStartsReady(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Nightly', 'timeToRunAt' => '00:00', 'status' => BackupTask::STATUS_RUNNING, 'lastRunAt' => new \DateTimeImmutable()]);

        $this->copyModal($user)->set('taskId', $task->getId())->set('timeToRun', '03:00')->call('copy');

        $copy = self::getContainer()->get(BackupTaskRepository::class)->findOneBy(['label' => 'Nightly (Copy)']);
        self::assertInstanceOf(BackupTask::class, $copy);
        self::assertSame(BackupTask::STATUS_READY, $copy->getStatus());
        self::assertNull($copy->getLastRunAt());
    }

    public function testACopyAtTheSameTimeOnTheSameServerIsRefused(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user, 'frequency' => 'daily', 'timeToRunAt' => '00:00']);

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->copyModal($user)->set('taskId', $task->getId())->call('copy');
    }

    /**
     * @param non-empty-string $message
     */
    #[DataProvider('invalidCopyValues')]
    public function testInvalidCopyValuesAreRefused(string $field, string $value, string $message): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user, 'timeToRunAt' => '00:00']);
        $other = BackupTaskFactory::createOne(['timeToRunAt' => '05:00']);
        $modal = $this->copyModal($user)->set('taskId', $task->getId())->set('timeToRun', '04:00')
            ->set($field, 'other' === $value ? $other->getId() : $value);

        $component = $this->component($modal);
        $component->validate(throw: false);
        self::assertStringStartsWith($message, (string) $component->getError($field)?->getMessage());

        $this->expectException(UnprocessableEntityHttpException::class);
        $modal->call('copy');
    }

    /**
     * @return iterable<array{string, string, non-empty-string}>
     */
    public static function invalidCopyValues(): iterable
    {
        yield ['frequency', 'invalid', 'The value you selected is not a valid choice.'];
        yield ['timeToRun', 'invalid', 'You have entered an invalid time.'];
        yield ['taskId', 'other', 'The selected backup task is invalid.'];
    }

    public function testALogIsDeletedByItsOwnerOnly(): void
    {
        $user = UserFactory::createOne();
        $log = BackupTaskLogFactory::createOne(['backupTask' => BackupTaskFactory::createOne(['user' => $user]), 'finishedAt' => new \DateTimeImmutable()]);
        $otherLog = BackupTaskLogFactory::createOne(['finishedAt' => new \DateTimeImmutable()]);
        $history = $this->createLiveComponent('BackupTasks:HistoryTable', [], $this->client)->actingAs($user);

        $history->call('delete', ['id' => $log->getId()]);
        self::assertSame(['type' => 'success', 'message' => 'Backup task log has been removed.'], self::dispatchedToast($history->render()));
        self::assertSame(1, self::getContainer()->get(EntityManagerInterface::class)->getRepository(BackupTaskLog::class)->count([]));

        $this->expectException(AccessDeniedException::class);
        $history->call('delete', ['id' => $otherLog->getId()]);
    }

    public function testAllLogsOfTheUserAreCleared(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user]);
        BackupTaskLogFactory::createMany(2, ['backupTask' => $task, 'finishedAt' => new \DateTimeImmutable()]);
        BackupTaskLogFactory::createOne(['backupTask' => $task]);
        BackupTaskLogFactory::createOne();

        $history = $this->createLiveComponent('BackupTasks:HistoryTable', [], $this->client)->actingAs($user)->call('clearAll');

        self::assertSame(['type' => 'success', 'message' => 'All your backup task logs have been removed.'], self::dispatchedToast($history->render()));
        self::assertSame(1, self::getContainer()->get(EntityManagerInterface::class)->getRepository(BackupTaskLog::class)->count([]));
    }

    public function testTheHistoryListsFinishedLogsTenPerPage(): void
    {
        $user = UserFactory::createOne();
        $task = BackupTaskFactory::createOne(['user' => $user, 'label' => 'Paged task']);
        BackupTaskLogFactory::createMany(11, ['backupTask' => $task, 'finishedAt' => new \DateTimeImmutable()]);
        BackupTaskLogFactory::createOne(['backupTask' => $task, 'output' => 'still running']);

        $html = $this->createLiveComponent('BackupTasks:HistoryTable', [], $this->client)->actingAs($user)->render()->toString();
        self::assertSame(10, substr_count($html, 'data-modal-trigger-name-param="backup-task-historic-log-'));
        self::assertStringNotContainsString('still running', $html);
        self::assertStringContainsString('backup-task-logs=2', $html);
    }

    private function table(User $user): TestLiveComponent
    {
        return $this->createLiveComponent('BackupTasks:TaskTable', [], $this->client)->actingAs($user);
    }

    private function row(User $user, BackupTask $task): TestLiveComponent
    {
        return $this->createLiveComponent('BackupTasks:TaskRow', ['task' => $task], $this->client)->actingAs($user);
    }

    private function copyModal(User $user): TestLiveComponent
    {
        return $this->createLiveComponent('BackupTasks:CopyTaskModal', [], $this->client)->actingAs($user);
    }

    private function component(TestLiveComponent $modal): CopyTaskModal
    {
        $component = $modal->component();
        self::assertInstanceOf(CopyTaskModal::class, $component);

        return $component;
    }

    private function refreshed(BackupTask $task): BackupTask
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $fresh = $entityManager->find(BackupTask::class, $task->getId());
        self::assertInstanceOf(BackupTask::class, $fresh);

        return $fresh;
    }
}
