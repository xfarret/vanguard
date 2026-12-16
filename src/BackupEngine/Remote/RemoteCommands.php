<?php

declare(strict_types=1);

namespace App\BackupEngine\Remote;

use App\BackupEngine\EngineSettings;
use App\BackupEngine\Exception\ArchiveException;
use App\BackupEngine\Exception\BackupException;
use App\BackupEngine\Exception\DatabaseDumpException;
use App\BackupEngine\Exception\SshConnectionException;
use App\BackupEngine\Model\DatabaseSettings;
use App\BackupEngine\Model\ScriptSettings;
use App\BackupEngine\Ssh\SftpClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Commandes lancées sur le serveur sauvegardé. Le texte des commandes est celui de
 * Laravel (App\Services\Backup\Backup et AbstractBackupTask) : les archives, les dumps
 * et le chiffrement restent identiques.
 */
final readonly class RemoteCommands
{
    /**
     * Dossiers exclus d'un projet Laravel (artisan, composer.json et package.json présents).
     */
    public const array LARAVEL_EXCLUSIONS = [
        'node_modules/*',
        'vendor/*',
        'storage/framework/*',
        'storage/logs/*',
        '.git/*',
        'bootstrap/cache/*',
        '.docker/*',
        '.github/*',
        '.idea/*',
        '.vscode/*',
    ];

    public function __construct(
        private LoggerInterface $logger,
        private EngineSettings $settings = new EngineSettings(),
    ) {
    }

    public function pathExists(SftpClient $sftp, string $path): bool
    {
        $this->ensureConnected($sftp);

        return false !== $sftp->stat($path);
    }

    public function isLaravelDirectory(SftpClient $sftp, string $sourcePath): bool
    {
        return false !== $sftp->stat($sourcePath.'/artisan')
            && false !== $sftp->stat($sourcePath.'/composer.json')
            && false !== $sftp->stat($sourcePath.'/package.json');
    }

    /**
     * Exclusions d'un projet Laravel, plus ses liens symboliques. Rien pour un autre dossier.
     *
     * @return list<string>
     */
    public function excludedDirectories(SftpClient $sftp, string $sourcePath): array
    {
        if (!$this->isLaravelDirectory($sftp, $sourcePath)) {
            return [];
        }
        $excluded = self::LARAVEL_EXCLUSIONS;
        $symlinks = $sftp->exec('find '.escapeshellarg($sourcePath).' -type l -printf "%P\n"');
        if (\is_string($symlinks) && '' !== $symlinks && '0' !== $symlinks) {
            foreach (array_filter(explode("\n", trim($symlinks))) as $symlink) {
                $excluded[] = $symlink;
            }
        }

        return $excluded;
    }

    public function directorySize(SftpClient $sftp, string $path): int
    {
        $this->ensureConnected($sftp);
        if (\in_array($sftp->exec('du --version'), [false, '', '0'], true)) {
            throw new SshConnectionException('The du command is not available on the remote server.');
        }
        $output = $sftp->exec('du -sb '.escapeshellarg($path).' | cut -f1');

        return \is_string($output) ? (int) trim($output) : 0;
    }

    public function fileSize(SftpClient $sftp, string $path): int
    {
        $output = $sftp->exec(\sprintf('stat -c %%s %s || echo "0"', escapeshellarg($path)));

        return \is_string($output) ? (int) trim($output) : 0;
    }

    /**
     * @param list<string> $excludeDirs
     */
    public function zipDirectory(SftpClient $sftp, string $sourcePath, string $remoteZipPath, array $excludeDirs = []): void
    {
        $this->ensureConnected($sftp);
        if ($this->isLaravelDirectory($sftp, $sourcePath)) {
            foreach (self::LARAVEL_EXCLUSIONS as $exclusion) {
                if (!\in_array($exclusion, $excludeDirs, true)) {
                    $excludeDirs[] = $exclusion;
                }
            }
        }

        $dirSizeOutput = $sftp->exec('du -sb '.escapeshellarg($sourcePath).' | cut -f1');
        $dirSize = \is_string($dirSizeOutput) ? trim($dirSizeOutput) : '';
        if (!is_numeric($dirSize)) {
            throw new ArchiveException('Failed to get directory size.');
        }
        $diskSpaceOutput = $sftp->exec('df -P '.escapeshellarg(\dirname($remoteZipPath)).' | tail -1 | awk \'{print $4}\'');
        $availableSpace = \is_string($diskSpaceOutput) ? (int) trim($diskSpaceOutput) * 1024 : 0;
        if (0 === $availableSpace) {
            throw new ArchiveException('Failed to get available disk space.');
        }
        if ($availableSpace < (int) $dirSize) {
            throw new ArchiveException('Not enough disk space to create the zip file.');
        }

        $logFile = $remoteZipPath.'.log';
        $zipCommand = self::zipCommand($sourcePath, $remoteZipPath, $excludeDirs);
        $this->logger->debug('Executing zip command with filtered output.', ['zip_command' => $zipCommand]);
        $result = false;
        for ($attempt = 1; $attempt <= $this->settings->zipRetryAttempts; ++$attempt) {
            $result = $this->execLongRunning($sftp, $zipCommand);
            if (false !== $result) {
                break;
            }
            $this->logger->warning('Command failed, retrying...', ['attempt' => $attempt, 'max_retries' => $this->settings->zipRetryAttempts]);
            if ($attempt < $this->settings->zipRetryAttempts && $this->settings->retryDelaySeconds > 0) {
                sleep($this->settings->retryDelaySeconds);
            }
        }
        $logOutput = $sftp->exec('cat '.escapeshellarg($logFile).' 2>/dev/null || echo ""');
        $errorFound = \is_string($logOutput) && (false !== stripos($logOutput, 'error') || false !== stripos($logOutput, 'failed'));
        $sftp->exec('rm -f '.escapeshellarg($logFile).' 2>/dev/null');
        if (false === $result || $errorFound) {
            $error = false === $result ? $sftp->getLastError() : $logOutput;
            throw new ArchiveException('Failed to zip the directory after multiple attempts: '.$error);
        }

        $fileCheck = $sftp->exec('test -f '.escapeshellarg($remoteZipPath).' && stat -c%s '.escapeshellarg($remoteZipPath));
        if (!\is_string($fileCheck)) {
            throw new ArchiveException('Failed to check zip file: Invalid output');
        }
        if (!is_numeric(trim($fileCheck))) {
            throw new ArchiveException('Zip file does not exist or is empty after zipping.');
        }
    }

    /**
     * @param list<string> $excludeDirs
     */
    public static function zipCommand(string $sourcePath, string $remoteZipPath, array $excludeDirs): string
    {
        $excludeArgs = implode(' ', array_map(static fn (string $dir): string => '--exclude='.escapeshellarg($dir), $excludeDirs));

        return 'cd '.escapeshellarg($sourcePath).
            ' && zip -rX '.escapeshellarg($remoteZipPath).
            ' . '.$excludeArgs.
            ' 2>&1 | grep -v "adding: " | grep -v "deflated" > '.escapeshellarg($remoteZipPath.'.log');
    }

    /**
     * Type de base installé sur le serveur : MySQL d'abord, puis PostgreSQL.
     */
    public function detectDatabaseType(SftpClient $sftp): string
    {
        $this->ensureConnected($sftp);
        $mysql = $sftp->exec('mysql --version 2>&1');
        if (\is_string($mysql) && false !== stripos($mysql, 'mysql') && false === stripos($mysql, 'not found')) {
            return DatabaseSettings::TYPE_MYSQL;
        }
        $psql = $sftp->exec('psql --version 2>&1');
        if (\is_string($psql) && false !== stripos($psql, 'psql') && false === stripos($psql, 'not found')) {
            return DatabaseSettings::TYPE_POSTGRESQL;
        }

        throw new DatabaseDumpException('No supported database found on the remote server.');
    }

    public static function dumpFileExtension(string $databaseType): string
    {
        return DatabaseSettings::TYPE_POSTGRESQL === $databaseType ? 'dump' : 'sql';
    }

    public function dumpDatabase(SftpClient $sftp, DatabaseSettings $database, string $databaseType, string $remoteDumpPath): void
    {
        $this->ensureConnected($sftp);
        $errorLogPath = $remoteDumpPath.'.error.log';
        $tempOutputPath = $remoteDumpPath.'.tmp';
        $cleanupCommand = '';
        if (DatabaseSettings::TYPE_MYSQL === $databaseType) {
            $optionFile = '/tmp/.my.cnf.'.uniqid('backup', true);
            $sftp->exec(self::mysqlOptionFileCommand($optionFile, $database));
            $cleanupCommand = \sprintf('rm -f %s', escapeshellarg($optionFile));
            $dumpCommand = self::mysqlDumpCommand($database, $optionFile, $tempOutputPath, $errorLogPath);
        } elseif (DatabaseSettings::TYPE_POSTGRESQL === $databaseType) {
            $dumpCommand = self::postgresDumpCommand($database, $tempOutputPath, $errorLogPath);
        } else {
            throw new DatabaseDumpException('Unsupported database type.');
        }
        $this->logger->debug('Database dump command.', ['command' => self::maskSecret($dumpCommand, $database->password)]);

        try {
            $this->execLongRunning($sftp, $dumpCommand);
            $errorOutput = $sftp->exec('cat '.escapeshellarg($errorLogPath));
            // mysqldump écrit ses avertissements (mot de passe en ligne de commande...) sur stderr.
            if (\is_string($errorOutput) && !\in_array(trim($errorOutput), ['', '0'], true)
                && (DatabaseSettings::TYPE_MYSQL !== $databaseType || false === stripos($errorOutput, 'warning'))) {
                $sftp->exec('rm -f '.escapeshellarg($tempOutputPath).' '.escapeshellarg($errorLogPath));
                throw new DatabaseDumpException('Error during database dump: '.$errorOutput);
            }

            $verifyCommand = DatabaseSettings::TYPE_MYSQL === $databaseType
                ? \sprintf('head -n 120 %s | grep -E "CREATE|INSERT|DROP" > /dev/null && echo "1" || echo "0"', escapeshellarg($tempOutputPath))
                : \sprintf('head -c 5 %s | grep -q "PGDMP" && echo "1" || echo "0"', escapeshellarg($tempOutputPath));
            if ('1' !== trim((string) $sftp->exec($verifyCommand))) {
                $sftp->exec('rm -f '.escapeshellarg($tempOutputPath).' '.escapeshellarg($errorLogPath));
                throw new DatabaseDumpException('Database dump verification failed. The dump file does not contain valid database content.');
            }

            $sftp->exec(\sprintf('mv %s %s', escapeshellarg($tempOutputPath), escapeshellarg($remoteDumpPath)));
            $sftp->exec('rm -f '.escapeshellarg($errorLogPath));
            if (0 === $this->fileSize($sftp, $remoteDumpPath)) {
                throw new DatabaseDumpException('Database dump file was not created or is empty.');
            }
        } finally {
            if ('' !== $cleanupCommand) {
                $sftp->exec($cleanupCommand);
            }
        }

        if (DatabaseSettings::TYPE_MYSQL === $databaseType) {
            $complete = trim((string) $sftp->exec(\sprintf('tail -n 10 %s | grep -q "Dump completed" && echo "1" || echo "0"', escapeshellarg($remoteDumpPath))));
            if ('1' !== $complete) {
                $this->logger->warning('MySQL dump may be incomplete. Missing "Dump completed" footer.', ['remote_dump_path' => $remoteDumpPath]);
            }
        }
    }

    public static function mysqlDumpCommand(DatabaseSettings $database, string $optionFile, string $outputPath, string $errorLogPath): string
    {
        $excludeTables = '';
        foreach ($database->excludedTables as $table) {
            $excludeTables .= ' --ignore-table='.escapeshellarg($database->name.'.'.$table);
        }

        return \sprintf(
            'mysqldump --defaults-file=%s --opt --add-drop-table --skip-lock-tables --single-transaction '.
            '--quick --set-charset --routines --triggers --events %s %s > %s 2> %s',
            escapeshellarg($optionFile),
            $excludeTables,
            escapeshellarg($database->name),
            escapeshellarg($outputPath),
            escapeshellarg($errorLogPath),
        );
    }

    /**
     * Format custom (-Fc) : compressé, restauré par pg_restore.
     */
    public static function postgresDumpCommand(DatabaseSettings $database, string $outputPath, string $errorLogPath): string
    {
        $excludeTables = '';
        foreach ($database->excludedTables as $table) {
            $excludeTables .= ' -T '.escapeshellarg($table);
        }

        return \sprintf(
            'PGPASSWORD=%s pg_dump%s -Fc -b %s %s > %s 2> %s',
            escapeshellarg($database->password),
            self::postgresConnectionOptions($database),
            $excludeTables,
            escapeshellarg($database->name),
            escapeshellarg($outputPath),
            escapeshellarg($errorLogPath),
        );
    }

    /**
     * Fichier d'options lisible par l'utilisateur seul : le mot de passe n'apparaît pas
     * dans la liste des processus.
     */
    public static function mysqlOptionFileCommand(string $path, DatabaseSettings $database): string
    {
        $quote = static fn (string $value): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
        $lines = ['[client]'];
        if (null !== $database->username) {
            $lines[] = 'user='.$quote($database->username);
        }
        if (null !== $database->host || null !== $database->port) {
            $lines[] = 'host='.$quote($database->host ?? '127.0.0.1');
        }
        if (null !== $database->port) {
            $lines[] = 'port='.$database->port;
        }
        $lines[] = 'password='.$quote($database->password);

        return \sprintf("(umask 077 && printf '%%s\\n' %s > %s)", implode(' ', array_map(escapeshellarg(...), $lines)), escapeshellarg($path));
    }

    /**
     * Avec un utilisateur et sans hôte, pg_dump passe par TCP sur localhost : la connexion
     * par socket exigerait que l'utilisateur système porte le même nom.
     */
    private static function postgresConnectionOptions(DatabaseSettings $database): string
    {
        $host = $database->host ?? (null !== $database->username ? 'localhost' : null);
        $options = '';
        if (null !== $host) {
            $options .= ' -h '.(null !== $database->host ? escapeshellarg($host) : $host);
        }
        if (null !== $database->port) {
            $options .= ' -p '.$database->port;
        }
        if (null !== $database->username) {
            $options .= ' -U '.escapeshellarg($database->username);
        }

        return $options;
    }

    /**
     * Chiffre le fichier sur place. Le fichier obtenu commence par l'IV (16 octets), suivi
     * du chiffré AES-256-CBC dont la clé dérive du mot de passe (PBKDF2, 100 000 itérations,
     * sans sel). C'est le format que Vanguard sait déchiffrer depuis Laravel.
     */
    public function encryptFile(SftpClient $sftp, string $remoteFilePath, #[\SensitiveParameter] string $password): void
    {
        if (\in_array($sftp->exec('command -v openssl'), [false, '', '0'], true)) {
            throw new BackupException('Required openssl command not found on the remote system.');
        }
        $result = $this->execLongRunning($sftp, self::encryptCommand($remoteFilePath, $password, random_bytes(16)));
        if (false === $result) {
            $error = $sftp->getLastError();
            throw new BackupException('Failed to encrypt the backup file: '.('' !== $error ? $error : 'Unknown error during encryption'));
        }
        if (false !== stripos($result, 'error')) {
            throw new BackupException('Failed to encrypt the backup file: '.$result);
        }
    }

    public static function encryptCommand(string $remoteFilePath, #[\SensitiveParameter] string $password, string $iv): string
    {
        $file = escapeshellarg($remoteFilePath);

        return \sprintf(
            'openssl enc -aes-256-cbc -in %s -out %s.enc -pass pass:%s -pbkdf2 -iter 100000 -nosalt && '.
            'echo -n %s | xxd -r -p | cat - %s.enc > %s.tmp && '.
            'mv %s.tmp %s && rm %s.enc',
            $file,
            $file,
            escapeshellarg($password),
            bin2hex($iv),
            $file,
            $file,
            $file,
            $file,
            $file,
        );
    }

    /**
     * Copie le script dans /tmp, le rend exécutable, le lance et le supprime.
     *
     * @return string sortie du script (stdout et stderr)
     */
    public function runScript(SftpClient $sftp, ScriptSettings $script): string
    {
        $path = '/tmp/script_'.Uuid::v4()->toRfc4122();
        try {
            if (!$sftp->put($path, $script->script)) {
                throw new BackupException('Unable to upload the script: '.$sftp->getLastError());
            }
            $sftp->exec('chmod +x '.$path);
            $output = $sftp->exec($path.' 2>&1');

            return false === $output ? '' : $output;
        } catch (\Throwable $throwable) {
            throw new BackupException('Script execution failed: '.$throwable->getMessage(), 0, $throwable);
        } finally {
            try {
                $sftp->exec('rm -f '.$path);
            } catch (\Throwable $throwable) {
                $this->logger->error('Failed to clean up script file: '.$throwable->getMessage());
            }
        }
    }

    /**
     * Retire la clé publique de Vanguard du fichier ~/.ssh/authorized_keys du serveur,
     * quand le serveur est supprimé de Vanguard. La clé est reconnue par son contenu
     * encodé, quels que soient les options et le commentaire de la ligne.
     *
     * Laravel passait la clé par preg_quote() à sed, qui lit « \+ » comme un opérateur :
     * une clé contenant « + » n'était jamais retirée.
     *
     * @return bool false si la clé n'était pas dans le fichier
     */
    public function removeAuthorizedKey(SftpClient $sftp, string $publicKey): bool
    {
        $path = '.ssh/authorized_keys';
        $content = $sftp->get($path);
        $fields = preg_split('/\s+/', trim($publicKey)) ?: [];
        $blob = $fields[1] ?? '';
        if (!\is_string($content) || '' === $blob) {
            return false;
        }
        $lines = explode("\n", $content);
        $kept = array_filter($lines, static fn (string $line): bool => !\in_array($blob, preg_split('/\s+/', trim($line)) ?: [], true));
        if (\count($kept) === \count($lines)) {
            return false;
        }
        if (!$sftp->put($path, implode("\n", $kept))) {
            throw new BackupException('Unable to update ~/.ssh/authorized_keys: '.$sftp->getLastError());
        }

        return true;
    }

    public static function maskSecret(string $command, string $secret): string
    {
        if ('' === $secret) {
            return $command;
        }

        return str_replace([escapeshellarg($secret), $secret], ["'********'", '********'], $command);
    }

    /**
     * Laravel lançait les commandes longues sans limite de durée et comptait sur Horizon
     * pour arrêter le job. Messenger n'interrompt pas un message en cours : la limite est
     * donc celle de la connexion SSH. Une commande interrompue lève une exception, pour
     * qu'un fichier incomplet ne soit pas envoyé.
     */
    private function execLongRunning(SftpClient $sftp, string $command): string|false
    {
        $sftp->setTimeout($this->settings->longCommandTimeout);
        try {
            $result = $sftp->exec($command);
            if ($sftp->isTimeout()) {
                throw new BackupException(\sprintf('The remote command did not finish within %d seconds.', $this->settings->longCommandTimeout));
            }

            return $result;
        } finally {
            $sftp->setTimeout($this->settings->sshCommandTimeout);
        }
    }

    private function ensureConnected(SftpClient $sftp): void
    {
        if (!$sftp->isConnected()) {
            throw new SshConnectionException('SFTP connection lost.');
        }
    }
}
