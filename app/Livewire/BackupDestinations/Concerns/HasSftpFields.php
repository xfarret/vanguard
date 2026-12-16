<?php

declare(strict_types=1);

namespace App\Livewire\BackupDestinations\Concerns;

use App\Models\BackupDestination;

/**
 * The SFTP fields of the backup destination forms.
 */
trait HasSftpFields
{
    public ?string $sftpHost = null;
    public ?string $sftpPort = '22';
    public ?string $sftpUsername = null;
    public ?string $sftpPath = null;

    /**
     * The validation rules of the SFTP fields.
     *
     * @return array<string, array<int, string>>
     */
    protected function sftpRules(): array
    {
        return [
            'sftpHost' => ['nullable', 'required_if:type,sftp', 'string', 'max:255'],
            'sftpPort' => ['nullable', 'required_if:type,sftp', 'integer', 'between:1,65535'],
            'sftpUsername' => ['nullable', 'required_if:type,sftp', 'string', 'max:255'],
            'sftpPath' => ['nullable', 'required_if:type,sftp', 'string', 'max:255', 'regex:/^\/([^\/\0]+\/?)*$/'],
        ];
    }

    /**
     * The validation messages of the SFTP fields.
     *
     * @return array<string, string>
     */
    protected function sftpMessages(): array
    {
        return [
            'sftpHost.required_if' => __('Please enter the host of the SFTP server.'),
            'sftpPort.required_if' => __('Please enter the SSH port of the SFTP server.'),
            'sftpPort.integer' => __('The SSH port must be a number between 1 and 65535.'),
            'sftpPort.between' => __('The SSH port must be a number between 1 and 65535.'),
            'sftpUsername.required_if' => __('Please enter the SSH username.'),
            'sftpPath.required_if' => __('Please enter the base directory on the SFTP server.'),
            'sftpPath.regex' => __('The base directory must be an absolute Unix path.'),
        ];
    }

    /**
     * The SFTP columns to save; emptied when the destination is not an SFTP one.
     *
     * @return array<string, int|string|null>
     */
    protected function sftpAttributes(): array
    {
        if ($this->type !== BackupDestination::TYPE_SFTP) {
            return ['sftp_host' => null, 'sftp_port' => null, 'sftp_username' => null, 'sftp_path' => null];
        }

        return [
            'sftp_host' => trim((string) $this->sftpHost),
            'sftp_port' => (int) $this->sftpPort,
            'sftp_username' => trim((string) $this->sftpUsername),
            'sftp_path' => trim((string) $this->sftpPath),
        ];
    }

    /**
     * Fill the SFTP fields from a backup destination.
     */
    protected function fillSftpFields(BackupDestination $backupDestination): void
    {
        $this->sftpHost = $backupDestination->getAttribute('sftp_host');
        $this->sftpPort = (string) ($backupDestination->getAttribute('sftp_port') ?? 22);
        $this->sftpUsername = $backupDestination->getAttribute('sftp_username');
        $this->sftpPath = $backupDestination->getAttribute('sftp_path');
    }
}
