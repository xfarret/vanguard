<?php

declare(strict_types=1);

use App\Livewire\BackupDestinations\CreateBackupDestinationForm;
use App\Livewire\BackupDestinations\UpdateBackupDestinationForm;
use App\Models\BackupDestination;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->user = User::factory()->create();
});

describe('create form', function (): void {
    it('creates an SFTP destination', function (): void {
        Livewire::actingAs($this->user)
            ->test(CreateBackupDestinationForm::class)
            ->set('label', 'Backup server')
            ->set('type', 'sftp')
            ->assertSee(__('Base Directory'))
            ->set('sftpHost', ' backup.example.com ')
            ->set('sftpPort', '2222')
            ->set('sftpUsername', 'backups')
            ->set('sftpPath', '/srv/backups')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('backup-destinations.index'));

        $destination = BackupDestination::where('label', 'Backup server')->firstOrFail();

        expect($destination->type)->toBe('sftp')
            ->and($destination->user_id)->toBe($this->user->id)
            ->and($destination->sftp_host)->toBe('backup.example.com')
            ->and($destination->sftp_port)->toBe(2222)
            ->and($destination->sftp_username)->toBe('backups')
            ->and($destination->sftp_path)->toBe('/srv/backups')
            ->and($destination->type())->toBe('SFTP')
            ->and($destination->isSftpConnection())->toBeTrue()
            ->and($destination->isS3Connection())->toBeFalse();
    });

    it('requires the SFTP fields', function (): void {
        Livewire::actingAs($this->user)
            ->test(CreateBackupDestinationForm::class)
            ->set('label', 'Backup server')
            ->set('type', 'sftp')
            ->set('sftpPort', '')
            ->call('submit')
            ->assertHasErrors(['sftpHost' => 'required_if', 'sftpPort' => 'required_if', 'sftpUsername' => 'required_if', 'sftpPath' => 'required_if']);
    });

    it('rejects an invalid port or a relative base directory', function (): void {
        Livewire::actingAs($this->user)
            ->test(CreateBackupDestinationForm::class)
            ->set('label', 'Backup server')
            ->set('type', 'sftp')
            ->set('sftpHost', 'backup.example.com')
            ->set('sftpPort', '70000')
            ->set('sftpUsername', 'backups')
            ->set('sftpPath', 'srv/backups')
            ->call('submit')
            ->assertHasErrors(['sftpPort' => 'between', 'sftpPath' => 'regex']);
    });

    it('does not require the SFTP fields for other types', function (): void {
        Livewire::actingAs($this->user)
            ->test(CreateBackupDestinationForm::class)
            ->set('label', 'Local')
            ->set('type', 'local')
            ->set('sftpHost', 'ignored.example.com')
            ->call('submit')
            ->assertHasNoErrors();

        expect(BackupDestination::where('label', 'Local')->firstOrFail()->sftp_host)->toBeNull();
    });
});

describe('update form', function (): void {
    it('loads and updates an SFTP destination', function (): void {
        $destination = BackupDestination::factory()->sftp()->create(['user_id' => $this->user->id]);

        Livewire::actingAs($this->user)
            ->test(UpdateBackupDestinationForm::class, ['backupDestination' => $destination])
            ->assertSet('sftpHost', 'backup.example.com')
            ->assertSet('sftpPort', '22')
            ->assertSet('sftpUsername', 'vanguard')
            ->assertSet('sftpPath', '/var/backups/vanguard')
            ->set('sftpPath', '/data/backups/')
            ->call('submit')
            ->assertHasNoErrors();

        expect($destination->fresh()->sftp_path)->toBe('/data/backups/');
    });

    it('clears the SFTP fields when the type changes', function (): void {
        $destination = BackupDestination::factory()->sftp()->create(['user_id' => $this->user->id]);

        Livewire::actingAs($this->user)
            ->test(UpdateBackupDestinationForm::class, ['backupDestination' => $destination])
            ->set('type', 'local')
            ->call('submit')
            ->assertHasNoErrors();

        $destination->refresh();

        expect($destination->type)->toBe('local')
            ->and($destination->sftp_host)->toBeNull()
            ->and($destination->sftp_path)->toBeNull();
    });
});

describe('API', function (): void {
    it('creates an SFTP destination', function (): void {
        Sanctum::actingAs($this->user, ['create-backup-destinations']);

        $this->postJson('/api/backup-destinations', [
            'label' => 'Backup server',
            'type' => 'sftp',
            'sftp_host' => 'backup.example.com',
            'sftp_username' => 'backups',
            'sftp_path' => '/srv/backups',
        ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'sftp')
            ->assertJsonPath('data.sftp_host', 'backup.example.com')
            ->assertJsonPath('data.sftp_port', 22)
            ->assertJsonPath('data.sftp_path', '/srv/backups')
            ->assertJsonMissingPath('data.s3_bucket_name');
    });

    it('validates the SFTP fields', function (): void {
        Sanctum::actingAs($this->user, ['create-backup-destinations']);

        $this->postJson('/api/backup-destinations', ['label' => 'Backup server', 'type' => 'sftp', 'sftp_path' => 'relative'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sftp_host', 'sftp_username', 'sftp_path']);
    });
});
