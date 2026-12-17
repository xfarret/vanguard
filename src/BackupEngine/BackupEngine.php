<?php

declare(strict_types=1);

namespace App\BackupEngine;

use App\BackupEngine\Destination\Destination;
use App\BackupEngine\Destination\DestinationFactory;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Model\BackupRequest;
use App\BackupEngine\Model\BackupResult;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ScriptSettings;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SftpClient;
use App\BackupEngine\Ssh\SshConnector;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Lance une sauvegarde de fichiers ou de base de données et rend son résultat. Les étapes,
 * les noms de fichiers et les messages du journal sont ceux de FileBackupTask et
 * DatabaseBackupTask dans Laravel.
 *
 * Le moteur ne lève pas d'exception pour un échec de sauvegarde : l'erreur est dans le
 * résultat et à la fin du journal. Le statut de la tâche, l'enregistrement du journal et
 * les notifications reviennent à l'application.
 */
final class BackupEngine
{
    private string $output = '';

    private ?int $size = null;

    private ?BackupObserver $observer = null;

    public function __construct(
        private readonly SshConnector $sshConnector,
        private readonly DestinationFactory $destinationFactory,
        private readonly RemoteCommands $commands,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly EngineSettings $settings = new EngineSettings(),
    ) {
    }

    public function run(BackupRequest $request, BackupObserver $observer): BackupResult
    {
        $this->output = '';
        $this->size = null;
        $this->observer = $observer;
        $startedAt = microtime(true);
        $this->logger->info('Starting backup task: '.$request->taskId);

        $this->log($request, 'Backup task initiated.');
        $fileName = null;
        $error = null;
        try {
            $fileName = BackupRequest::TYPE_DATABASE === $request->type
                ? $this->backupDatabase($request, $observer)
                : $this->backupFiles($request, $observer);
            $this->log($request, 'Backup task has been completed.');
        } catch (\Throwable $throwable) {
            $error = $throwable;
            $this->output .= 'Error in backup process: '.$throwable->getMessage()."\n";
            $this->logger->error(\sprintf('Error in backup process for task %d: %s', $request->taskId, $throwable->getMessage()), ['exception' => $throwable]);
            $observer->onOutput($this->output);
        } finally {
            $this->observer = null;
        }

        return new BackupResult(!$error instanceof \Throwable, $this->output, microtime(true) - $startedAt, $this->size, $error instanceof \Throwable ? null : $fileName, $error);
    }

    /**
     * [préfixe_]backup_<id>_<AAAAMMJJHHMMSS>.<extension>, l'heure en UTC comme dans Laravel.
     */
    public function backupFileName(BackupRequest $request, string $extension): string
    {
        $prefix = null !== $request->appendedFileName ? $request->appendedFileName.'_' : '';
        $now = $this->clock->now()->setTimezone(new \DateTimeZone($this->settings->fileNameTimezone));

        return \sprintf('%sbackup_%d_%s.%s', $prefix, $request->taskId, $now->format('YmdHis'), $extension);
    }

    private function backupFiles(BackupRequest $request, BackupObserver $observer): string
    {
        $sourcePath = (string) $request->sourcePath;
        $sftp = $this->connect($request, $observer);
        $this->runScripts($request, $observer, $sftp, $request->preBackupScripts, 'Pre-backup');

        if (!$this->commands->pathExists($sftp, $sourcePath)) {
            throw new BackupException('The path specified does not exist.');
        }
        $observer->onProgress();
        $excludeDirs = $this->commands->excludedDirectories($sftp, $sourcePath);
        if ($this->commands->isLaravelDirectory($sftp, $sourcePath)) {
            $this->log($request, 'Laravel project detected. Standard Laravel folder exclusions will be applied.');
        }
        $dirSize = $this->commands->directorySize($sftp, $sourcePath);
        $this->log($request, \sprintf("Source directory '%s' size: %s MB.", $sourcePath, number_format($dirSize / 1024 / 1024, 1)));
        if ($dirSize > $this->settings->fileSizeLimit) {
            throw new BackupException('Directory size exceeds the limit.');
        }

        $fileName = $this->backupFileName($request, 'zip');
        $remotePath = '/tmp/'.$fileName;
        $this->commands->zipDirectory($sftp, $sourcePath, $remotePath, $excludeDirs);
        $this->log($request, \sprintf('Directory compression complete. Archive location: %s.', $remotePath));
        $this->measure($sftp, $remotePath);
        $this->encrypt($request, $sftp, $remotePath);
        $observer->onProgress();

        $destination = $this->destinationFactory->create($request->destination, $sftp, $request->storePath);
        if (!$destination->upload($sftp, $remotePath, $fileName, $request->storePath)) {
            throw new BackupException('Failed to upload the zip file to destination.');
        }
        $this->rotate($request, $destination, '.zip');
        $this->log($request, \sprintf('File backup has been uploaded to %s - %s: %s', $request->destination->label, $request->destination->typeLabel(), $fileName));
        $this->finish($request, $observer, $sftp, $remotePath);

        return $fileName;
    }

    private function backupDatabase(BackupRequest $request, BackupObserver $observer): string
    {
        $database = $request->database;
        if (!$database instanceof \App\BackupEngine\Model\DatabaseSettings || '' === $database->password) {
            throw new BackupException('Please provide a database password for the remote server.');
        }
        $sftp = $this->connect($request, $observer);
        $this->runScripts($request, $observer, $sftp, $request->preBackupScripts, 'Pre-backup');

        $type = $database->type;
        if (null === $type) {
            $type = $this->commands->detectDatabaseType($sftp);
            $this->log($request, 'Detected database type: '.ucfirst($type).'.');
        } else {
            $this->log($request, 'Configured database type: '.ucfirst($type).'.');
        }
        if (null !== $database->host || null !== $database->port) {
            $this->log($request, \sprintf('Connecting to the database at %s:%s.', $database->host ?? 'localhost', $database->port ?? 'default port'));
        }
        $observer->onProgress();

        $fileName = $this->backupFileName($request, RemoteCommands::dumpFileExtension($type));
        $remotePath = '/tmp/'.$fileName;
        $this->commands->dumpDatabase($sftp, $database, $type, $remotePath);
        $this->measure($sftp, $remotePath);
        $this->encrypt($request, $sftp, $remotePath);

        $destination = $this->destinationFactory->create($request->destination, $sftp, $request->storePath);
        if (!$destination->upload($sftp, $remotePath, $fileName, $request->storePath)) {
            throw new BackupException('Failed to upload the dump file to destination.');
        }
        $observer->onProgress();
        // Sans filtre d'extension : la rotation compte aussi les anciens dumps .sql de PostgreSQL.
        $this->rotate($request, $destination, '');
        $this->log($request, \sprintf('Database backup has been uploaded to %s - %s: %s', $request->destination->label, $request->destination->typeLabel(), $fileName));
        $this->finish($request, $observer, $sftp, $remotePath);

        return $fileName;
    }

    private function connect(BackupRequest $request, BackupObserver $observer): SftpClient
    {
        $this->log($request, 'Attempting to connect to remote server.');
        $server = $request->server;
        $sftp = $this->sshConnector->connect($server->host, $server->port, $server->username, $this->settings->sshCommandTimeout);
        $observer->onServerReachable();
        $this->log($request, 'Secure SSH connection established with the remote server.');

        return $sftp;
    }

    /**
     * @param list<ScriptSettings> $scripts
     */
    private function runScripts(BackupRequest $request, BackupObserver $observer, SftpClient $sftp, array $scripts, string $stage): void
    {
        if ([] === $scripts) {
            return;
        }
        foreach ($scripts as $script) {
            try {
                $output = $this->commands->runScript($sftp, $script);
            } catch (\Throwable $throwable) {
                $observer->onScriptFinished($script, $throwable->getMessage(), false);
                $this->log($request, $stage.' script failed: '.$throwable->getMessage());
                throw new BackupException($stage.' script execution failed: '.$throwable->getMessage(), 0, $throwable);
            }
            $observer->onScriptFinished($script, $output, true);
            if ('' !== $output && '0' !== $output) {
                $this->log($request, $stage.' script output: '.$output);
            }
        }
        $this->log($request, $stage.' script found for this backup task.');
    }

    private function encrypt(BackupRequest $request, SftpClient $sftp, string $remotePath): void
    {
        if (!$request->hasEncryption()) {
            return;
        }
        $this->log($request, 'Encrypting backup file.');
        $this->commands->encryptFile($sftp, $remotePath, (string) $request->encryptionPassword);
        $this->log($request, 'Backup file encrypted successfully.');
        $this->measure($sftp, $remotePath);
    }

    /**
     * Garde les $maximumBackupsToKeep sauvegardes les plus récentes de la tâche. La
     * destination locale n'a jamais eu de rotation dans Laravel. Un échec est journalisé
     * sans faire échouer la sauvegarde.
     */
    private function rotate(BackupRequest $request, Destination $destination, string $extension): void
    {
        if (!$request->isRotatingBackups() || DestinationSettings::TYPE_LOCAL === $request->destination->type) {
            return;
        }
        try {
            $files = $destination->listFiles(\sprintf('*backup_%d_*%s', $request->taskId, $extension));
            while (\count($files) > $request->maximumBackupsToKeep) {
                $destination->deleteFile((string) array_pop($files));
            }
        } catch (\Throwable $throwable) {
            $this->logger->error('Error rotating old backups.', ['error' => $throwable->getMessage()]);
        }
        $this->log($request, \sprintf('Initiating backup rotation. Retention limit: %d backups.', $request->maximumBackupsToKeep));
    }

    private function finish(BackupRequest $request, BackupObserver $observer, SftpClient $sftp, string $remotePath): void
    {
        $sftp->delete($remotePath);
        $this->log($request, 'Temporary server file removed after successful backup operation.');
        $this->runScripts($request, $observer, $sftp, $request->postBackupScripts, 'Post-backup');
    }

    private function measure(SftpClient $sftp, string $remotePath): void
    {
        $size = $this->commands->fileSize($sftp, $remotePath);
        if ($size > 0) {
            $this->size = $size;
        }
    }

    private function log(BackupRequest $request, string $message): void
    {
        $timestamp = $this->clock->now()->setTimezone(new \DateTimeZone($request->timezone))->format('d-m-Y H:i:s');
        $this->output .= '['.$timestamp.'] '.$message."\n";
        // Laravel n'enregistrait le journal qu'au début et à la fin de la sauvegarde.
        $this->observer?->onOutput($this->output);
    }
}
