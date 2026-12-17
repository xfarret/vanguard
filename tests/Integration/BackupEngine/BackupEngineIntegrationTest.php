<?php

declare(strict_types=1);

namespace App\Tests\Integration\BackupEngine;

use App\BackupEngine\BackupEngine;
use App\BackupEngine\Destination\DefaultDestinationFactory;
use App\BackupEngine\EngineSettings;
use App\BackupEngine\Model\BackupRequest;
use App\BackupEngine\Model\BackupResult;
use App\BackupEngine\Model\DatabaseSettings;
use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ScriptSettings;
use App\BackupEngine\Remote\RemoteCommands;
use App\BackupEngine\Ssh\SftpClient;
use App\Tests\Unit\BackupEngine\Fake\RecordingObserver;
use AsyncAws\S3\S3Client;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Sauvegardes réelles depuis le conteneur backup-target vers Garage, le conteneur SFTP et
 * le disque du serveur, avec le contenu des archives et des dumps vérifié.
 */
final class BackupEngineIntegrationTest extends TestCase
{
    private const string ENCRYPTION_PASSWORD = "mot de passe 'difficile'";

    private string $prefix;

    private MockClock $clock;

    private DefaultDestinationFactory $destinations;

    private SftpClient $target;

    private ?SftpClient $sftpDestination = null;

    protected function setUp(): void
    {
        DockerServices::skipUnlessAvailable($this);
        if (!class_exists(\ZipArchive::class)) {
            self::markTestSkipped('Extension PHP zip absente.');
        }
        $this->prefix = 'it'.bin2hex(random_bytes(4));
        $this->clock = new MockClock('2026-12-16 10:20:30', 'UTC');
        $this->destinations = new DefaultDestinationFactory(DockerServices::connector(), new NullLogger(), $this->settings());
        $this->target = DockerServices::connector()->connect(DockerServices::HOST, DockerServices::TARGET_PORT, 'vanguard', 30);
    }

    protected function tearDown(): void
    {
        if (!isset($this->prefix, $this->target)) {
            return;
        }
        $this->target->exec('rm -rf /home/vanguard/backups');
        foreach ($this->sftp()->rawlist('/upload/'.$this->prefix) ?: [] as $name => $attributes) {
            $this->sftp()->delete('/upload/'.$this->prefix.'/'.$name, false);
        }
        $this->sftp()->delete('/upload/'.$this->prefix, true);
        $s3 = $this->s3();
        foreach ($s3->listObjectsV2(['Bucket' => 'vanguard-backups', 'Prefix' => $this->prefix.'/'])->getContents() as $object) {
            $s3->deleteObject(['Bucket' => 'vanguard-backups', 'Key' => (string) $object->getKey()])->resolve();
        }
    }

    public function testItBacksUpALaravelProjectToSftpWithScripts(): void
    {
        $result = $this->backup(new BackupRequest(
            taskId: 1,
            type: BackupRequest::TYPE_FILES,
            server: DockerServices::target(),
            destination: DockerServices::sftp(),
            sourcePath: '/srv/laravel',
            storePath: $this->prefix,
            preBackupScripts: [new ScriptSettings('pre', 'Avant', "#!/bin/sh\necho avant > /tmp/pre-backup.txt\necho pre-ok")],
            postBackupScripts: [new ScriptSettings('post', 'Après', "#!/bin/sh\necho post-ok")],
        ));

        self::assertSame('backup_1_20261216102030.zip', $result->fileName);
        self::assertStringContainsString('Laravel project detected.', $result->output);
        self::assertStringContainsString('Pre-backup script output: pre-ok', $result->output);
        self::assertStringContainsString('Post-backup script output: post-ok', $result->output);
        self::assertSame("avant\n", $this->target->exec('cat /tmp/pre-backup.txt'));

        $entries = $this->zipEntries((string) $this->sftp()->get('/upload/'.$this->prefix.'/backup_1_20261216102030.zip'));
        self::assertContains('app/Kernel.php', $entries);
        self::assertContains('artisan', $entries);
        foreach (['vendor/acme/file.php', 'node_modules/left-pad/index.js', 'storage/logs/laravel.log'] as $excluded) {
            self::assertNotContains($excluded, $entries);
        }
        self::assertSame('', $this->target->exec('ls /tmp/backup_1_* 2>/dev/null'));
    }

    public function testItBacksUpAnEncryptedDirectoryToGarage(): void
    {
        $result = $this->backup(new BackupRequest(
            taskId: 2,
            type: BackupRequest::TYPE_FILES,
            server: DockerServices::target(),
            destination: DockerServices::garage(),
            sourcePath: '/srv/site',
            storePath: $this->prefix,
            encryptionPassword: self::ENCRYPTION_PASSWORD,
            appendedFileName: 'site',
        ));

        self::assertSame('site_backup_2_20261216102030.zip', $result->fileName);
        $object = $this->s3()->getObject(['Bucket' => 'vanguard-backups', 'Key' => $this->prefix.'/site_backup_2_20261216102030.zip'])->getBody()->getContentAsString();
        self::assertSame(\strlen($object), $result->size);
        self::assertStringStartsNotWith('PK', $object);

        $archive = self::decrypt($object, self::ENCRYPTION_PASSWORD);
        $zip = $this->openZip($archive);
        self::assertSame(200000, $zip->statName('images/photo.bin')['size'] ?? null);
        self::assertSame("<h1>Vanguard</h1>\n", $zip->getFromName('index.html'));
    }

    public function testItBacksUpPostgresqlOnTheServerItself(): void
    {
        $this->backup(new BackupRequest(
            taskId: 3,
            type: BackupRequest::TYPE_DATABASE,
            server: DockerServices::target(),
            destination: DockerServices::local(),
            database: new DatabaseSettings('shop', 'app-secret', 'app', DatabaseSettings::TYPE_POSTGRESQL, excludedTables: ['sessions']),
            storePath: '/home/vanguard/backups',
        ));

        $dump = '/home/vanguard/backups/backup_3_20261216102030.dump';
        self::assertSame('PGDMP', $this->target->exec('head -c 5 '.$dump));
        $toc = (string) $this->target->exec('pg_restore -l '.$dump);
        self::assertStringContainsString('TABLE DATA public products', $toc);
        self::assertStringNotContainsString('TABLE public sessions', $toc);
        self::assertStringNotContainsString('TABLE DATA public sessions', $toc);
    }

    public function testItBacksUpMariadbOnAnotherHostToGarageAndRotates(): void
    {
        $database = new DatabaseSettings('shop', 'app-secret', 'app', host: 'mariadb', port: 3306, excludedTables: ['sessions']);
        foreach (['10:20:30', '10:20:31', '10:20:32'] as $time) {
            $this->clock->modify('2026-12-16 '.$time);
            $result = $this->backup(new BackupRequest(
                taskId: 4,
                type: BackupRequest::TYPE_DATABASE,
                server: DockerServices::target(),
                destination: DockerServices::garage(),
                database: $database,
                storePath: $this->prefix,
                appendedFileName: $this->prefix,
                maximumBackupsToKeep: 2,
            ));
            sleep(1);
        }

        self::assertStringContainsString('Detected database type: Mysql.', $result->output);
        self::assertStringContainsString('Connecting to the database at mariadb:3306.', $result->output);
        $keys = [];
        foreach ($this->s3()->listObjectsV2(['Bucket' => 'vanguard-backups', 'Prefix' => $this->prefix.'/'])->getContents() as $object) {
            $keys[] = (string) $object->getKey();
        }
        sort($keys);
        self::assertSame([$this->prefix.'/'.$this->prefix.'_backup_4_20261216102031.sql', $this->prefix.'/'.$this->prefix.'_backup_4_20261216102032.sql'], $keys);
        $sql = $this->s3()->getObject(['Bucket' => 'vanguard-backups', 'Key' => $keys[1]])->getBody()->getContentAsString();
        self::assertStringContainsString('CREATE TABLE `products`', $sql);
        self::assertStringNotContainsString('CREATE TABLE `sessions`', $sql);
        self::assertStringContainsString('Dump completed', $sql);
    }

    public function testItReportsAMissingDirectory(): void
    {
        $result = $this->engine()->run(new BackupRequest(1, BackupRequest::TYPE_FILES, DockerServices::target(), DockerServices::sftp(), sourcePath: '/srv/missing'), new RecordingObserver());

        self::assertFalse($result->successful);
        self::assertStringEndsWith("Error in backup process: The path specified does not exist.\n", $result->output);
    }

    /**
     * Déchiffre comme Vanguard : les 16 premiers octets sont ignorés, la clé et l'IV
     * viennent du mot de passe (PBKDF2-SHA256, 100 000 itérations, sans sel).
     */
    private static function decrypt(string $content, string $password): string
    {
        $derived = hash_pbkdf2('sha256', $password, '', 100000, 48, true);
        $plain = openssl_decrypt(substr($content, 16), 'aes-256-cbc', substr($derived, 0, 32), \OPENSSL_RAW_DATA, substr($derived, 32, 16));
        self::assertIsString($plain, 'Le fichier chiffré ne se déchiffre pas.');

        return $plain;
    }

    private function backup(BackupRequest $request): BackupResult
    {
        $result = $this->engine()->run($request, new RecordingObserver());
        self::assertTrue($result->successful, $result->output);

        return $result;
    }

    private function engine(): BackupEngine
    {
        return new BackupEngine(DockerServices::connector(), $this->destinations, new RemoteCommands(new NullLogger(), $this->settings()), $this->clock, new NullLogger(), $this->settings());
    }

    private function settings(): EngineSettings
    {
        return new EngineSettings(retryDelaySeconds: 0);
    }

    private function sftp(): SftpClient
    {
        return $this->sftpDestination ??= DockerServices::connector()->connect(DockerServices::HOST, DockerServices::SFTP_PORT, 'vanguard', 30);
    }

    private function s3(): S3Client
    {
        return $this->destinations->s3Client(DockerServices::garage());
    }

    /**
     * @return list<string>
     */
    private function zipEntries(string $archive): array
    {
        $zip = $this->openZip($archive);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $entries[] = (string) $zip->getNameIndex($i);
        }

        return $entries;
    }

    private function openZip(string $archive): \ZipArchive
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $archive);
        register_shutdown_function(static fn (): bool => @unlink($path));
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path), 'Archive zip illisible.');

        return $zip;
    }
}
