<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\RemoteServer;
use App\Entity\Taggable;
use App\Entity\User;
use App\Repository\TaggableRepository;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\NotificationStreamFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\TagFactory;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\BackupTasks\CreateBackupTaskForm;
use App\Twig\Components\BackupTasks\UpdateBackupTaskForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Feature/BackupTasks/Livewire (CreateBackupTaskForm, UpdateBackupTaskForm,
 * DeleteBackupTaskForm), DatabaseConnection et Pages de Laravel.
 */
final class BackupTaskFormsTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    private User $user;

    private RemoteServer $server;

    private BackupDestination $destination;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->user = UserFactory::createOne();
        $this->server = RemoteServerFactory::createOne(['user' => $this->user, 'databasePassword' => 'secret']);
        $this->destination = BackupDestinationFactory::createOne(['user' => $this->user]);
        $this->client->loginUser($this->user);
    }

    public function testThePagesAreRenderedForTheOwner(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination, 'label' => 'Nightly files']);

        $this->client->request('GET', '/backup-tasks/create');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Backup Details');

        $this->client->request('GET', '/backup-tasks/edit/'.$task->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Remove Backup Task');
        self::assertInputValueSame('backup_task[label]', 'Nightly files');

        $this->client->request('GET', '/backup-tasks/edit/'.BackupTaskFactory::createOne()->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testATaskIsCreatedWithItsTagsAndStreams(): void
    {
        $tags = TagFactory::createMany(2, ['user' => $this->user]);
        $streams = NotificationStreamFactory::createMany(2, ['user' => $this->user, 'type' => 'email', 'value' => 'test@example.com']);

        $this->createForm()->submitForm(['backup_task' => [
            ...$this->filesTask(),
            'description' => 'This is a test backup task.',
            'appendedFileName' => 'test-backup',
            'storePath' => '/my-cool-backups',
            'excludedDatabaseTables' => 'table1,table2',
            'tags' => array_map(static fn ($tag): string => (string) $tag->getId(), $tags),
            'notificationStreams' => array_map(static fn ($stream): string => (string) $stream->getId(), $streams),
            'encryptionPassword' => 'password123',
        ]], 'submit');

        self::assertResponseRedirects('/backup-tasks');
        $task = $this->onlyTask();
        self::assertSame($this->user->getId(), $task->getUser()->getId());
        self::assertSame($this->server->getId(), $task->getRemoteServer()?->getId());
        self::assertSame($this->destination->getId(), $task->getBackupDestination()->getId());
        self::assertSame('This is a test backup task.', $task->getDescription());
        self::assertSame('/var/www/html', $task->getSourcePath());
        self::assertSame('daily', $task->getFrequency());
        self::assertSame('00:00', $task->getTimeToRunAt());
        self::assertNull($task->getCustomCronExpression());
        self::assertSame('test-backup', $task->getAppendedFileName());
        self::assertSame('/my-cool-backups', $task->getStorePath());
        self::assertSame('table1,table2', $task->getExcludedDatabaseTables());
        self::assertSame('password123', $task->getEncryptionPassword());
        self::assertSame(BackupTask::STATUS_READY, $task->getStatus());
        self::assertCount(2, $task->getNotificationStreams());
        self::assertCount(2, self::getContainer()->get(TaggableRepository::class)->findBy(['taggableType' => Taggable::TYPE_BACKUP_TASK, 'taggableId' => $task->getId()]));
    }

    public function testATaskIsCreatedWithACustomCronExpression(): void
    {
        $this->createForm()->submitForm(['backup_task' => [...$this->filesTask(), 'useCustomCron' => '1', 'cronExpression' => '0 0 * * *']], 'submit');

        $task = $this->onlyTask();
        self::assertNull($task->getFrequency());
        self::assertNull($task->getTimeToRunAt());
        self::assertSame('0 0 * * *', $task->getCustomCronExpression());
    }

    public function testTheTimeIsConvertedFromTheTimezoneOfTheUser(): void
    {
        self::mockTime('2026-01-14 12:00:00');
        $this->user->setTimezone('America/New_York');
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->createForm()->submitForm(['backup_task' => [...$this->filesTask(), 'timeToRun' => '00:00']], 'submit');

        self::assertSame('05:00', $this->onlyTask()->getTimeToRunAt());
    }

    public function testAWeeklyTaskKeepsTheChosenDayInUtc(): void
    {
        self::mockTime('2026-01-14 12:00:00');
        $this->user->setTimezone('Europe/Paris');
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->createForm()->submitForm(['backup_task' => [...$this->filesTask(), 'frequency' => 'weekly', 'weeklyDay' => '1', 'timeToRun' => '00:30']], 'submit');

        $task = $this->onlyTask();
        self::assertSame('23:30', $task->getTimeToRunAt());
        self::assertSame(0, $task->getWeeklyDay());
    }

    public function testRequiredFieldsAreValidated(): void
    {
        $this->expectErrors($this->createForm(), ['label' => '', 'backupDestination' => ''], ['Please enter a label for the backup task.', 'Please choose a backup destination.']);
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>, string}>
     */
    public static function provideInvalidFields(): iterable
    {
        yield 'nom de fichier avec un espace' => [['appendedFileName' => 'test backup'], 'The appended file name may only contain letters, numbers, dashes, and underscores.'];
        yield 'dossier de destination' => [['storePath' => 'not-a-valid-path'], 'The path must be a valid Unix path.'];
        yield 'dossier source' => [['sourcePath' => 'C:\var\www\html'], 'The path must be a valid Unix path.'];
        yield 'tables exclues' => [['excludedDatabaseTables' => 'table1 table2'], 'The Excluded Database Tables field format is invalid.'];
        yield 'description trop longue' => [['description' => 'This description is far too long for the field because it goes on and on beyond one hundred characters.'], 'Your description must be less than 100 characters.'];
        yield 'sauvegardes à garder' => [['backupsToKeep' => '51'], 'You cannot store more than 50 backups.'];
        yield 'étiquette inconnue' => [['tags' => ['999']], 'One or more of the selected tags do not exist.'];
        yield 'cron invalide' => [['useCustomCron' => '1', 'cronExpression' => 'every day'], 'You have entered an invalid cron expression.'];
        yield 'cron vide' => [['useCustomCron' => '1', 'cronExpression' => ''], 'Please enter a cron expression for the backup task.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('provideInvalidFields')]
    public function testInvalidFieldsAreRefused(array $values, string $message): void
    {
        $this->expectErrors($this->createForm(), [...$this->filesTask(), ...$values], [$message]);
    }

    public function testTagsAndStreamsOfOtherUsersAreRefused(): void
    {
        $this->expectErrors($this->createForm(), [...$this->filesTask(), 'tags' => [(string) TagFactory::createOne()->getId()]], ['One or more of the selected tags do not exist.']);
        $this->expectErrors($this->createForm(), [...$this->filesTask(), 'notificationStreams' => [(string) NotificationStreamFactory::createOne()->getId()]], ['notificationStreams']);
        $this->expectErrors($this->createForm(), [...$this->filesTask(), 'remoteServer' => (string) RemoteServerFactory::createOne()->getId()], ['The selected remote server is invalid.']);
    }

    public function testAnotherTaskOfTheServerCannotRunAtTheSameTime(): void
    {
        BackupTaskFactory::createOne(['user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination, 'timeToRunAt' => '00:00']);

        $this->expectErrors($this->createForm(), $this->filesTask(), ['The scheduled time for this remote server is already taken. Please choose a different time.']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidDatabaseConnections(): iterable
    {
        yield 'type inconnu' => ['databaseType', 'oracle'];
        yield 'hôte avec une espace' => ['databaseHost', 'db host'];
        yield 'hôte avec un caractère du shell' => ['databaseHost', 'db;rm'];
        yield 'port qui n\'est pas un nombre' => ['databasePort', 'abc'];
        yield 'port hors limites' => ['databasePort', '70000'];
    }

    #[DataProvider('provideInvalidDatabaseConnections')]
    public function testTheDatabaseConnectionIsValidated(string $field, string $value): void
    {
        $this->expectErrors($this->createForm(), [...$this->databaseTask(), $field => $value], [$field]);
    }

    public function testADatabaseTaskStoresItsConnection(): void
    {
        $this->createForm()->submitForm(['backup_task' => [...$this->databaseTask(), 'databaseType' => 'postgresql', 'databaseHost' => ' db.internal ', 'databasePort' => '5444']], 'submit');

        $task = $this->onlyTask();
        self::assertSame('postgresql', $task->getDatabaseType());
        self::assertSame('db.internal', $task->getDatabaseHost());
        self::assertSame(5444, $task->getDatabasePort());
    }

    public function testAFilesTaskStoresNoDatabaseConnection(): void
    {
        $this->createForm()->submitForm(['backup_task' => [...$this->filesTask(), 'databaseType' => 'mysql', 'databaseHost' => 'db.internal', 'databasePort' => '3306']], 'submit');

        $task = $this->onlyTask();
        self::assertNull($task->getDatabaseType());
        self::assertNull($task->getDatabaseHost());
        self::assertNull($task->getDatabasePort());
    }

    public function testEachStepIsValidatedBeforeTheNextOne(): void
    {
        $component = $this->createLiveComponent('BackupTasks:CreateBackupTaskForm', client: $this->client)->actingAs(UserFactory::createOne());

        $this->expectErrors($component, [], ['Please enter a label for the backup task.'], 'nextStep');
        $component->set('backup_task.label', 'Test Backup Task')->call('nextStep');
        self::assertSame(2, self::createComponent($component)->currentStep);

        try {
            $component->call('nextStep');
            self::fail('L\'étape aurait dû être refusée.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertStringContainsString('Please choose a remote server.', $exception->getMessage());
            self::assertStringContainsString('Please choose a backup destination.', $exception->getMessage());
            self::assertStringNotContainsString('source path', $exception->getMessage());
        }
    }

    public function testTheSummaryListsTheTask(): void
    {
        $component = $this->createForm();
        $component->set('backup_task.label', 'Summary task')->call('nextStep')->call('nextStep');
        $component->set('backup_task.sourcePath', '/var/www/html')->call('nextStep')->call('nextStep')->call('nextStep');

        $html = $component->render()->toString();
        self::assertStringContainsString('Review Your Backup Task', $html);
        self::assertStringContainsString('Summary task', $html);
        self::assertStringContainsString('Daily at 00:00', $html);
    }

    public function testAPresetFillsTheCronExpression(): void
    {
        $component = $this->createForm();
        $component->set('cronPresetSearch', 'friday');

        $html = $component->render()->toString();
        self::assertStringContainsString('Every Friday at midnight', $html);
        self::assertStringNotContainsString('Every Monday at midnight', $html);

        $component->call('setPreset', ['expression' => '0 0 * * 5']);
        self::assertSame('0 0 * * 5', self::createComponent($component)->formValues['cronExpression']);
    }

    public function testTheOwnerCanUpdateTheTask(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination, 'encryptionPassword' => 'kept']);
        $tags = TagFactory::createMany(2, ['user' => $this->user]);
        $streams = NotificationStreamFactory::createMany(2, ['user' => $this->user, 'type' => 'email', 'value' => 'test@example.com']);

        $this->updateForm($task)->submitForm(['backup_task' => [
            'label' => 'Updated Label',
            'description' => 'Updated Description',
            'frequency' => 'weekly',
            'weeklyDay' => '3',
            'timeToRun' => '12:00',
            'backupsToKeep' => '10',
            'backupType' => 'database',
            'databaseName' => 'database_name',
            'appendedFileName' => 'appended_file_name',
            'storePath' => '/my-cool-backups',
            'excludedDatabaseTables' => 'table1,table2',
            'tags' => array_map(static fn ($tag): string => (string) $tag->getId(), $tags),
            'notificationStreams' => array_map(static fn ($stream): string => (string) $stream->getId(), $streams),
            'encryptionPassword' => '',
        ]], 'submit');

        self::assertResponseRedirects('/backup-tasks');
        $updated = $this->onlyTask();
        self::assertSame('Updated Label', $updated->getLabel());
        self::assertSame('weekly', $updated->getFrequency());
        self::assertSame(3, $updated->getWeeklyDay());
        self::assertSame('12:00', $updated->getTimeToRunAt());
        self::assertSame(10, $updated->getMaximumBackupsToKeep());
        self::assertSame('database', $updated->getType());
        self::assertSame('database_name', $updated->getDatabaseName());
        self::assertSame('kept', $updated->getEncryptionPassword());
        self::assertCount(2, $updated->getNotificationStreams());
        self::assertCount(2, self::getContainer()->get(TaggableRepository::class)->tagsOf($updated));
    }

    public function testTheOwnerCanSwitchToACustomCron(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination]);

        $this->updateForm($task)->submitForm(['backup_task' => ['useCustomCron' => '1', 'cronExpression' => '0 0 * * *']], 'submit');

        $updated = $this->onlyTask();
        self::assertSame('0 0 * * *', $updated->getCustomCronExpression());
        self::assertNull($updated->getFrequency());
        self::assertNull($updated->getTimeToRunAt());
    }

    public function testTheUpdateFormShowsAndClearsTheDatabaseConnection(): void
    {
        $task = BackupTaskFactory::createOne([
            'user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination,
            'type' => 'database', 'databaseName' => 'pricing', 'sourcePath' => null,
            'databaseType' => 'postgresql', 'databaseHost' => 'db.internal', 'databasePort' => 5444,
        ]);
        $component = $this->updateForm($task);
        self::assertSame('postgresql', self::updateComponent($component)->formValues['databaseType']);
        self::assertSame('db.internal', self::updateComponent($component)->formValues['databaseHost']);
        self::assertSame('5444', self::updateComponent($component)->formValues['databasePort']);
        self::assertStringContainsString('Database Host', $component->render()->toString());

        $component->submitForm(['backup_task' => ['databaseType' => '', 'databaseHost' => '', 'databasePort' => '']], 'submit');

        $updated = $this->onlyTask();
        self::assertNull($updated->getDatabaseType());
        self::assertNull($updated->getDatabaseHost());
        self::assertNull($updated->getDatabasePort());
    }

    public function testUpdatingKeepsTheRequiredRules(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination]);

        $this->expectErrors($this->updateForm($task), ['label' => '', 'backupDestination' => '', 'backupType' => ''], ['Please enter a label for the backup task.', 'Please choose a backup destination.', 'Please choose a backup type.']);
    }

    public function testAnotherUserCannotUpdateOrRemoveTheTask(): void
    {
        $task = BackupTaskFactory::createOne(['label' => 'Original']);

        try {
            $this->updateForm($task)->submitForm(['backup_task' => ['label' => 'Hacked']], 'submit');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
        }
        try {
            $this->createLiveComponent('BackupTasks:DeleteBackupTaskForm', ['task' => $task], $this->client)->actingAs($this->user)->call('delete');
            self::fail("L'action aurait dû être refusée.");
        } catch (AccessDeniedException) {
        }
        BackupTaskFactory::assert()->exists(['id' => $task->getId(), 'label' => 'Original']);
    }

    public function testTheOwnerCanRemoveTheTask(): void
    {
        $task = BackupTaskFactory::createOne(['user' => $this->user, 'remoteServer' => $this->server, 'backupDestination' => $this->destination]);
        $id = $task->getId();

        $this->createLiveComponent('BackupTasks:DeleteBackupTaskForm', ['task' => $task], $this->client)->actingAs($this->user)->call('delete');

        self::assertResponseRedirects('/backup-tasks');
        BackupTaskFactory::assert()->notExists(['id' => $id]);
    }

    /**
     * @return array<string, string>
     */
    private function filesTask(): array
    {
        return [
            'label' => 'Test Backup Task',
            'sourcePath' => '/var/www/html',
            'remoteServer' => (string) $this->server->getId(),
            'backupDestination' => (string) $this->destination->getId(),
            'frequency' => 'daily',
            'timeToRun' => '00:00',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function databaseTask(): array
    {
        return [...$this->filesTask(), 'backupType' => 'database', 'databaseName' => 'shop', 'sourcePath' => ''];
    }

    private function createForm(): TestLiveComponent
    {
        return $this->createLiveComponent('BackupTasks:CreateBackupTaskForm', client: $this->client)->actingAs($this->user);
    }

    private function updateForm(BackupTask $task): TestLiveComponent
    {
        return $this->createLiveComponent('BackupTasks:UpdateBackupTaskForm', ['task' => $task], $this->client)->actingAs($this->user);
    }

    private static function createComponent(TestLiveComponent $component): CreateBackupTaskForm
    {
        $form = $component->component();
        self::assertInstanceOf(CreateBackupTaskForm::class, $form);

        return $form;
    }

    private static function updateComponent(TestLiveComponent $component): UpdateBackupTaskForm
    {
        $form = $component->component();
        self::assertInstanceOf(UpdateBackupTaskForm::class, $form);

        return $form;
    }

    private function onlyTask(): BackupTask
    {
        $tasks = BackupTaskFactory::repository()->findBy(['user' => $this->user]);
        self::assertCount(1, $tasks);

        return $tasks[0];
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string>         $messages
     */
    private function expectErrors(TestLiveComponent $component, array $values, array $messages, string $action = 'submit'): void
    {
        try {
            $component->submitForm(['backup_task' => $values], $action);
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException $exception) {
            foreach ($messages as $message) {
                self::assertStringContainsString($message, $exception->getMessage());
            }
        }
    }
}
