<?php

declare(strict_types=1);

use App\Livewire\BackupTasks\Forms\CreateBackupTaskForm;
use App\Livewire\BackupTasks\Forms\UpdateBackupTaskForm;
use App\Models\BackupDestination;
use App\Models\BackupTask;
use App\Models\RemoteServer;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->server = RemoteServer::factory()->create(['user_id' => $this->user->id, 'database_password' => encrypt('secret')]);
    $this->destination = BackupDestination::factory()->create(['user_id' => $this->user->id]);
});

function fillDatabaseTask(Testable $testable, RemoteServer $server, BackupDestination $destination): Testable
{
    return $testable
        ->set('label', 'Pricing')
        ->set('backupType', BackupTask::TYPE_DATABASE)
        ->set('remoteServerId', $server->getAttribute('id'))
        ->set('backupDestinationId', (string) $destination->getAttribute('id'))
        ->set('databaseName', 'pricing')
        ->set('frequency', 'daily')
        ->set('timeToRun', '03:00');
}

test('a database task stores its database type, host and port', function (): void {
    $this->actingAs($this->user);

    fillDatabaseTask(Livewire::test(CreateBackupTaskForm::class), $this->server, $this->destination)
        ->set('databaseType', 'postgresql')
        ->set('databaseHost', ' 172.17.0.1 ')
        ->set('databasePort', '5444')
        ->call('submit')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('backup_tasks', [
        'label' => 'Pricing',
        'database_type' => 'postgresql',
        'database_host' => '172.17.0.1',
        'database_port' => 5444,
    ]);
});

test('a database task without a type, host or port keeps the detection', function (): void {
    $this->actingAs($this->user);

    fillDatabaseTask(Livewire::test(CreateBackupTaskForm::class), $this->server, $this->destination)
        ->call('submit')
        ->assertHasNoErrors();

    $task = BackupTask::where('label', 'Pricing')->firstOrFail();

    expect($task->database_type)->toBeNull()
        ->and($task->database_host)->toBeNull()
        ->and($task->database_port)->toBeNull()
        ->and($task->configuredDatabaseType())->toBeNull();
});

test('a files task stores no database connection', function (): void {
    $this->actingAs($this->user);

    Livewire::test(CreateBackupTaskForm::class)
        ->set('label', 'Files')
        ->set('sourcePath', '/var/www')
        ->set('remoteServerId', $this->server->id)
        ->set('backupDestinationId', (string) $this->destination->id)
        ->set('databaseType', 'mysql')
        ->set('databaseHost', 'db.internal')
        ->set('databasePort', '3306')
        ->call('submit')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('backup_tasks', ['label' => 'Files', 'database_type' => null, 'database_host' => null, 'database_port' => null]);
});

test('the database connection fields are validated', function (string $field, string $value): void {
    $this->actingAs($this->user);

    fillDatabaseTask(Livewire::test(CreateBackupTaskForm::class), $this->server, $this->destination)
        ->set($field, $value)
        ->call('submit')
        ->assertHasErrors($field);
})->with([
    'unknown type' => ['databaseType', 'oracle'],
    'host with a space' => ['databaseHost', 'db host'],
    'host with a shell character' => ['databaseHost', 'db;rm'],
    'port that is not a number' => ['databasePort', 'abc'],
    'port out of range' => ['databasePort', '70000'],
]);

test('the update form shows and saves the database connection', function (): void {
    $this->actingAs($this->user);

    $task = BackupTask::factory()->create([
        'user_id' => $this->user->id,
        'remote_server_id' => $this->server->id,
        'backup_destination_id' => $this->destination->id,
        'type' => BackupTask::TYPE_DATABASE,
        'description' => 'Pricing database',
        'database_name' => 'pricing',
        'source_path' => null,
        'database_type' => 'postgresql',
        'database_host' => 'db.internal',
        'database_port' => 5444,
    ]);

    Livewire::test(UpdateBackupTaskForm::class, ['backupTask' => $task])
        ->assertSet('databaseType', 'postgresql')
        ->assertSet('databaseHost', 'db.internal')
        ->assertSet('databasePort', '5444')
        ->assertSee('Database Host')
        ->set('databaseType', '')
        ->set('databaseHost', '')
        ->set('databasePort', '')
        ->call('submit')
        ->assertHasNoErrors();

    expect($task->fresh())
        ->database_type->toBeNull()
        ->database_host->toBeNull()
        ->database_port->toBeNull();
});

test('the API stores and returns the database connection', function (): void {
    Sanctum::actingAs($this->user, ['create-backup-tasks']);

    $response = $this->postJson('/api/backup-tasks', [
        'remote_server_id' => $this->server->id,
        'backup_destination_id' => $this->destination->id,
        'label' => 'Pricing',
        'frequency' => 'daily',
        'maximum_backups_to_keep' => 5,
        'type' => 'database',
        'database_name' => 'pricing',
        'database_type' => 'postgresql',
        'database_host' => 'db.internal',
        'database_port' => 5444,
        'time_to_run_at' => '03:00',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.database_connection', ['type' => 'postgresql', 'host' => 'db.internal', 'port' => 5444]);
});

test('the API rejects an unsupported database type', function (): void {
    Sanctum::actingAs($this->user, ['create-backup-tasks']);

    $this->postJson('/api/backup-tasks', [
        'remote_server_id' => $this->server->id,
        'backup_destination_id' => $this->destination->id,
        'label' => 'Pricing',
        'frequency' => 'daily',
        'maximum_backups_to_keep' => 5,
        'type' => 'database',
        'database_name' => 'pricing',
        'database_type' => 'oracle',
        'time_to_run_at' => '03:00',
    ])->assertUnprocessable()->assertJsonValidationErrors('database_type');
});
