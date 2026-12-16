<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Destination;

use App\BackupEngine\Destination\SftpDestination;
use App\BackupEngine\Exception\DestinationException;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests Laravel : tests/Unit/Services/Backup/Destinations/SftpTest.php.
 */
final class SftpDestinationTest extends TestCase
{
    private FakeSftpClient $source;

    private FakeSftpClient $target;

    protected function setUp(): void
    {
        $this->source = new FakeSftpClient();
        $this->source->files['/tmp/backup.zip'] = 'archive';
        $this->target = new FakeSftpClient();
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function paths(): iterable
    {
        yield 'sans dossier de rangement' => ['/upload', null, '/upload/backup.zip'];
        yield 'dossier de rangement' => ['/upload', 'site/daily', '/upload/site/daily/backup.zip'];
        yield 'dossier de base répété' => ['/upload/', '/upload/site', '/upload/site/backup.zip'];
        yield 'dossier voisin du dossier de base' => ['/upload', '/upload-old/site', '/upload/upload-old/site/backup.zip'];
        yield 'racine' => ['/', 'site', '/site/backup.zip'];
    }

    #[DataProvider('paths')]
    public function testItBuildsThePathInTheBaseDirectory(string $basePath, ?string $storePath, string $expected): void
    {
        self::assertSame($expected, $this->destination($basePath, $storePath)->fullPath('backup.zip', $storePath));
    }

    public function testItUploadsIntoTheStorePathAndCreatesIt(): void
    {
        self::assertTrue($this->destination('/upload', 'site')->upload($this->source, '/tmp/backup.zip', 'backup.zip', 'site'));

        self::assertSame(['/upload/site/backup.zip' => 'archive'], $this->target->files);
        self::assertSame(['/upload/site'], $this->target->directories);
    }

    /**
     * Le fichier passe du serveur sauvegardé à la destination par morceaux : ni fichier
     * temporaire sur Vanguard, ni fichier entier en mémoire.
     */
    public function testItStreamsTheFileByChunksWithoutATemporaryFile(): void
    {
        $content = random_bytes(10000);
        $this->source->files['/tmp/backup.zip'] = $content;
        $this->target->packetSize = 1000;
        $before = glob(sys_get_temp_dir().'/sftp*') ?: [];

        self::assertTrue($this->destination('/upload', null, chunkSize: 4096)->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));

        self::assertSame($content, $this->target->files['/upload/backup.zip']);
        self::assertSame([['/tmp/backup.zip', 0, 4096], ['/tmp/backup.zip', 4096, 4096], ['/tmp/backup.zip', 8192, 1808]], $this->source->reads);
        self::assertSame($before, glob(sys_get_temp_dir().'/sftp*') ?: []);
    }

    public function testItSendsAnEmptyFile(): void
    {
        $this->source->files['/tmp/backup.zip'] = '';

        self::assertTrue($this->destination('/upload', null)->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        self::assertSame('', $this->target->files['/upload/backup.zip']);
        self::assertSame([], $this->source->reads);
    }

    public function testItFailsWhenTheStorePathCannotBeCreated(): void
    {
        $this->target->failMkdir = true;

        self::assertFalse($this->destination('/upload', 'site')->upload($this->source, '/tmp/backup.zip', 'backup.zip', 'site'));
        self::assertSame([], $this->target->files);
    }

    public function testItFailsAfterEveryAttempt(): void
    {
        $this->target->failPut = true;

        self::assertFalse($this->destination('/upload', null)->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
    }

    public function testItFailsWhenTheFileCannotBeReadFromTheSourceServer(): void
    {
        self::assertFalse($this->destination('/upload', null)->upload($this->source, '/tmp/missing.zip', 'backup.zip', null));
        self::assertSame([], $this->target->files);
    }

    public function testItRemovesAPartialFileWhenTheSourceStopsAnswering(): void
    {
        $this->source->files['/tmp/backup.zip'] = random_bytes(10000);
        $this->source->failReadsFrom = 4096;

        self::assertFalse($this->destination('/upload', null, chunkSize: 4096)->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        self::assertArrayNotHasKey('/upload/backup.zip', $this->target->files);
    }

    public function testItListsTheMatchingFilesNewestFirst(): void
    {
        $this->target->directories[] = '/upload/site';
        foreach (['backup_7_1.zip' => 100, 'backup_7_3.zip' => 300, 'backup_7_2.zip' => 200, 'backup_8_1.zip' => 400] as $name => $mtime) {
            $this->target->files['/upload/site/'.$name] = '';
            $this->target->mtimes['/upload/site/'.$name] = $mtime;
        }

        self::assertSame(
            ['/upload/site/backup_7_3.zip', '/upload/site/backup_7_2.zip', '/upload/site/backup_7_1.zip'],
            $this->destination('/upload', 'site')->listFiles('*backup_7_*.zip'),
        );
        self::assertSame([], $this->destination('/upload', 'missing')->listFiles('*'));
    }

    public function testItDeletesByFullOrRelativePath(): void
    {
        $this->target->files['/upload/a.zip'] = '';
        $this->target->files['/upload/b.zip'] = '';
        $destination = $this->destination('/upload', null);

        $destination->deleteFile('/upload/a.zip');
        $destination->deleteFile('b.zip');

        self::assertSame([], $this->target->files);
        $this->expectException(DestinationException::class);
        $destination->deleteFile('c.zip');
    }

    private function destination(string $basePath, ?string $storePath, int $chunkSize = SftpDestination::CHUNK_SIZE): SftpDestination
    {
        return new SftpDestination($this->target, $basePath, $storePath, new NullLogger(), 0, chunkSize: $chunkSize);
    }
}
