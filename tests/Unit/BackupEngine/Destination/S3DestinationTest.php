<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Destination;

use App\BackupEngine\Destination\S3Destination;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests Laravel : tests/Unit/Services/Backup/Destinations/S3Test.php.
 */
final class S3DestinationTest extends TestCase
{
    private MockHandler $handler;

    /** @var list<CommandInterface> */
    private array $commands = [];

    private FakeSftpClient $source;

    protected function setUp(): void
    {
        $this->handler = new MockHandler();
        $this->source = new FakeSftpClient();
        $this->source->files['/tmp/backup.zip'] = 'archive';
    }

    public function testItStreamsTheRemoteFilePartByPart(): void
    {
        $this->queue(new Result(['UploadId' => 'u1']), new Result(['ETag' => 'e1']), new Result([]));

        self::assertTrue($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', '/site'));

        self::assertSame(['CreateMultipartUpload', 'UploadPart', 'CompleteMultipartUpload'], $this->names());
        self::assertSame('site/backup.zip', $this->commands[0]['Key']);
        self::assertSame('archive', (string) $this->commands[1]['Body']);
        self::assertSame([['PartNumber' => 1, 'ETag' => 'e1']], $this->commands[2]['MultipartUpload']['Parts']);
    }

    public function testItRetriesAPartThatFails(): void
    {
        $this->queue(new Result(['UploadId' => 'u1']), $this->error(), new Result(['ETag' => 'e1']), new Result([]));

        self::assertTrue($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        self::assertSame(['CreateMultipartUpload', 'UploadPart', 'UploadPart', 'CompleteMultipartUpload'], $this->names());
    }

    public function testItAbortsTheUploadWhenAPartKeepsFailing(): void
    {
        $this->queue(new Result(['UploadId' => 'u1']), $this->error(), $this->error(), $this->error(), new Result([]));

        self::assertFalse($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        $names = $this->names();
        self::assertSame('AbortMultipartUpload', $names[\count($names) - 1]);
    }

    public function testItFailsWhenTheSizeCannotBeRead(): void
    {
        self::assertFalse($this->destination()->upload($this->source, '/tmp/missing.zip', 'backup.zip', null));
        self::assertSame([], $this->commands);
    }

    public function testItUploadsAnEmptyFileInOneRequest(): void
    {
        $this->source->files['/tmp/backup.zip'] = '';
        $this->queue(new Result([]));

        self::assertTrue($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        self::assertSame(['PutObject'], $this->names());
    }

    public function testItSizesThePartsToStayWithinTheLimit(): void
    {
        self::assertSame(S3Destination::MIN_PART_SIZE, S3Destination::partSize(1024));
        self::assertSame(S3Destination::MIN_PART_SIZE, S3Destination::partSize(S3Destination::MIN_PART_SIZE * S3Destination::MAX_PARTS));
        $size = 500 * 1024 ** 3;
        $part = S3Destination::partSize($size);
        self::assertSame(0, $part % 1048576);
        self::assertLessThanOrEqual(S3Destination::MAX_PARTS, (int) ceil($size / $part));
    }

    public function testItListsTheBackupsOfATaskNewestFirst(): void
    {
        $this->queue(new Result(['Contents' => [
            ['Key' => 'site/backup_7_1.zip', 'LastModified' => new \DateTimeImmutable('2026-01-01')],
            ['Key' => 'site/nightly_backup_7_3.zip', 'LastModified' => new \DateTimeImmutable('2026-01-03')],
            ['Key' => 'site/backup_70_2.zip', 'LastModified' => new \DateTimeImmutable('2026-01-02')],
        ]]));

        self::assertSame(['site/nightly_backup_7_3.zip', 'site/backup_7_1.zip'], $this->destination()->listFiles('*backup_7_*.zip'));
    }

    public function testItDeletesAFile(): void
    {
        $this->queue(new Result([]));

        $this->destination()->deleteFile('site/backup.zip');

        self::assertSame('site/backup.zip', $this->commands[0]['Key']);
    }

    private function destination(): S3Destination
    {
        $client = new S3Client([
            'region' => 'us-east-1',
            'credentials' => ['key' => 'key', 'secret' => 'secret'],
            'handler' => $this->handler,
            'retries' => 0,
        ]);

        return new S3Destination($client, 'bucket', new NullLogger(), 0);
    }

    /**
     * @param Result<string, mixed>|\Closure(CommandInterface): S3Exception ...$results
     */
    private function queue(Result|\Closure ...$results): void
    {
        foreach ($results as $result) {
            $this->handler->append(function (CommandInterface $command) use ($result): Result|S3Exception {
                $this->commands[] = $command;

                return $result instanceof \Closure ? $result($command) : $result;
            });
        }
    }

    private function error(): \Closure
    {
        return static fn (CommandInterface $command): S3Exception => new S3Exception('Service unavailable', $command);
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return array_map(static fn (CommandInterface $command): string => $command->getName(), $this->commands);
    }
}
