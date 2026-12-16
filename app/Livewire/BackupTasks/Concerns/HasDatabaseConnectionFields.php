<?php

declare(strict_types=1);

namespace App\Livewire\BackupTasks\Concerns;

use App\Models\BackupTask;
use App\Services\Backup\BackupConstants;

/**
 * Database engine, host and port of a database backup task.
 *
 * An empty engine keeps the detection on the remote server; an empty host
 * dumps the database server of the remote server itself.
 */
trait HasDatabaseConnectionFields
{
    public ?string $databaseType = '';

    public ?string $databaseHost = null;

    public ?string $databasePort = null;

    public function updatedDatabaseHost(): void
    {
        $this->databaseHost = $this->databaseHost !== null ? trim($this->databaseHost) : null;
    }

    public function updatedDatabasePort(): void
    {
        $this->databasePort = $this->databasePort !== null ? trim($this->databasePort) : null;
    }

    /**
     * @return array<string, string>
     */
    public function databaseTypeOptions(): array
    {
        return [
            '' => (string) __('Detect automatically'),
            BackupConstants::DATABASE_TYPE_MYSQL => 'MySQL / MariaDB',
            BackupConstants::DATABASE_TYPE_POSTGRESQL => 'PostgreSQL',
        ];
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function databaseConnectionRules(): array
    {
        return [
            'databaseType' => ['nullable', 'string', 'in:' . BackupConstants::DATABASE_TYPE_MYSQL . ',' . BackupConstants::DATABASE_TYPE_POSTGRESQL],
            'databaseHost' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'databasePort' => ['nullable', 'integer', 'between:1,65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function databaseConnectionMessages(): array
    {
        return [
            'databaseType.in' => (string) __('Please choose a supported database type.'),
            'databaseHost.regex' => (string) __('Please enter a valid host name or IP address.'),
            'databasePort.integer' => (string) __('The port must be a number.'),
            'databasePort.between' => (string) __('The port must be between 1 and 65535.'),
        ];
    }

    /**
     * The attributes to store, emptied for a files backup.
     *
     * @return array{database_type: ?string, database_host: ?string, database_port: ?int}
     */
    protected function databaseConnectionAttributes(): array
    {
        if ($this->backupType !== BackupTask::TYPE_DATABASE) {
            return ['database_type' => null, 'database_host' => null, 'database_port' => null];
        }

        $host = trim((string) $this->databaseHost);
        $port = trim((string) $this->databasePort);

        return [
            'database_type' => in_array($this->databaseType, [null, ''], true) ? null : $this->databaseType,
            'database_host' => $host === '' ? null : $host,
            'database_port' => $port === '' ? null : (int) $port,
        ];
    }

    protected function fillDatabaseConnectionFields(BackupTask $backupTask): void
    {
        $this->databaseType = $backupTask->configuredDatabaseType() ?? '';
        $this->databaseHost = $backupTask->databaseHost();
        $port = $backupTask->databasePort();
        $this->databasePort = $port !== null ? (string) $port : null;
    }

    /**
     * A readable summary of the database connection.
     */
    protected function databaseConnectionSummary(): string
    {
        $type = $this->databaseTypeOptions()[(string) $this->databaseType] ?? (string) $this->databaseType;
        $host = trim((string) $this->databaseHost);
        $port = trim((string) $this->databasePort);

        $target = $host === '' && $port === ''
            ? (string) __('database server of the remote server')
            : ($host === '' ? 'localhost' : $host) . ($port === '' ? '' : ':' . $port);

        return $type . ' — ' . $target;
    }
}
