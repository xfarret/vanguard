<?php

declare(strict_types=1);

use App\Livewire\RemoteServers\CreateRemoteServerForm;
use App\Models\RemoteServer;
use App\Models\User;

test('create remote server form is rendered', function (): void {

    Livewire::test(CreateRemoteServerForm::class)
        ->assertStatus(200);
});

test('a user can create a remote server that we cannot connect to', function (): void {

    $component = Livewire::test(CreateRemoteServerForm::class)
        ->set('label', 'Test Server')
        ->set('host', '127.0.0.1')
        ->set('username', 'test')
        ->set('port', 22)
        ->call('submit');

    $component->assertSet('showingConnectionView', true);
    $component->assertSet('canConnectToRemoteServer', false);

    $this->assertDatabaseMissing('remote_servers', [
        'label' => 'Test Server',
        'ip_address' => '127.0.0.1',
        'username' => 'test',
        'port' => 22,
    ]);
});

test('a user can create a remote server that we can connect to', function (): void {

    $user = User::factory()->create();

    $this->actingAs($user);

    $component = Livewire::test(CreateRemoteServerForm::class)
        ->set('label', 'Test Server')
        ->set('host', '127.0.0.1')
        ->set('username', 'test')
        ->set('port', 22)
        ->set('databasePassword', 'password')
        ->set('testOverride', true) // This is a test override to allow the test to bypass the connection check
        ->call('submit');

    $component->assertSet('showingConnectionView', true);
    $component->assertSet('canConnectToRemoteServer', true);

    $component->assertDispatched('serverAdded');

    $remoteServer = RemoteServer::where('label', 'Test Server')->first();

    $this->assertDatabaseHas('remote_servers', [
        'label' => 'Test Server',
        'ip_address' => '127.0.0.1',
        'username' => 'test',
        'port' => 22,
        'user_id' => $user->id,
    ]);

    $this->assertTrue($remoteServer->hasDatabasePassword());
    $this->assertEquals('password', $remoteServer->getDecryptedDatabasePassword());
});

test('required fields are required', function (): void {

    Livewire::test(CreateRemoteServerForm::class)
        ->call('submit')
        ->assertHasErrors(['label', 'host'])
        ->assertHasNoErrors(['username', 'port']);
});

test('username and port are required when the ssh tunnel is used', function (): void {

    Livewire::test(CreateRemoteServerForm::class)
        ->set('useTunnelSSH', true)
        ->call('submit')
        ->assertHasErrors(['label', 'host', 'username', 'port']);
});

test('the ip address must be an ip address', function (): void {

    Livewire::test(CreateRemoteServerForm::class)
        ->set('host', 'not an ip address')
        ->call('submit')
        ->assertHasErrors(['host']);
});

test('ip addresses must be unique', function (): void {

    $remoteServer = RemoteServer::factory()->create();

    Livewire::test(CreateRemoteServerForm::class)
        ->set('host', $remoteServer->ip_address)
        ->call('submit')
        ->assertHasErrors(['host']);
});

test('port must be in valid range', function (): void {

    Livewire::test(CreateRemoteServerForm::class)
        ->set('port', 0)
        ->call('submit')
        ->assertHasErrors(['port']);

    Livewire::test(CreateRemoteServerForm::class)
        ->set('port', 65536)
        ->call('submit')
        ->assertHasErrors(['port']);
});

test('username is set correctly after provider method called', function (): void {
    Toaster::fake();

    $component = Livewire::test(CreateRemoteServerForm::class)
        ->set('username', 'test')
        ->call('usingServerProvider', 'ploi');

    $component->assertSet('username', 'ploi');

    Toaster::assertDispatched('The username has been updated to ":username".', ['username' => 'ploi']);
});

test('a user can set a database username when creating a remote server', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(CreateRemoteServerForm::class)
        ->set('label', 'Database Server')
        ->set('host', '127.0.0.1')
        ->set('username', 'sshuser')
        ->set('port', 22)
        ->set('databaseUsername', 'backup_user')
        ->set('databasePassword', 'password')
        ->set('testOverride', true)
        ->call('submit')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('remote_servers', [
        'label' => 'Database Server',
        'username' => 'sshuser',
        'database_username' => 'backup_user',
    ]);
});

test('the database username is stored as null when left empty', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(CreateRemoteServerForm::class)
        ->set('label', 'Database Server')
        ->set('host', '127.0.0.1')
        ->set('username', 'sshuser')
        ->set('port', 22)
        ->set('databaseUsername', '')
        ->set('testOverride', true)
        ->call('submit')
        ->assertHasNoErrors();

    expect(RemoteServer::where('label', 'Database Server')->first()->database_username)->toBeNull();
});

test('the database username cannot contain shell characters', function (): void {
    Livewire::test(CreateRemoteServerForm::class)
        ->set('label', 'Database Server')
        ->set('host', '127.0.0.1')
        ->set('databaseUsername', 'user$(whoami)')
        ->call('submit')
        ->assertHasErrors(['databaseUsername' => 'regex']);
});
