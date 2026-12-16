<?php

declare(strict_types=1);

use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\S3;
use Aws\Api\DateTimeResult;
use Aws\S3\S3Client;
use Mockery\MockInterface;
use Psr\Http\Message\StreamInterface;

beforeEach(function (): void {
    $this->s3Client = Mockery::mock(S3Client::class);
    $this->bucketName = 'test-bucket';
    $this->s3 = new S3($this->s3Client, $this->bucketName);
});

afterEach(function (): void {
    Mockery::close();
});

it('lists files', function (): void {
    $mockContents = [
        ['Key' => 'file1.txt', 'LastModified' => new DateTimeResult('2023-01-01T00:00:00Z')],
        ['Key' => 'file2.txt', 'LastModified' => new DateTimeResult('2023-01-02T00:00:00Z')],
    ];

    $this->s3Client->shouldReceive('listObjects')
        ->with(['Bucket' => $this->bucketName])
        ->andReturn(['Contents' => $mockContents]);

    $result = $this->s3->listFiles('file');

    expect($result)->toBe(['file2.txt', 'file1.txt']);
});

it('deletes a file', function (): void {
    $this->s3Client->shouldReceive('deleteObject')
        ->with([
            'Bucket' => $this->bucketName,
            'Key' => 'file1.txt',
        ])
        ->once();

    $this->s3->deleteFile('file1.txt');
});

it('gets full path', function (): void {
    $result1 = $this->s3->getFullPath('file.txt', null);
    $result2 = $this->s3->getFullPath('file.txt', 'storage/path');

    expect($result1)->toBe('file.txt')
        ->and($result2)->toBe('storage/path/file.txt');
});

it('logs start of streaming', function (): void {
    $method = new ReflectionMethod(S3::class, 'logStartStreaming');

    $method->invokeArgs($this->s3, ['/remote/path', 'file.txt', 'storage/path/file.txt']);

    // If we get here without exceptions, the test passes
    expect(true)->toBeTrue();
});

it('logs successful streaming', function (): void {
    $method = new ReflectionMethod(S3::class, 'logSuccessfulStreaming');

    $method->invokeArgs($this->s3, ['storage/path/file.txt']);

    // If we get here without exceptions, the test passes
    expect(true)->toBeTrue();
});

it('lists the backups of a task with a wildcard pattern', function (): void {
    $this->s3Client->shouldReceive('listObjects')->andReturn(['Contents' => [
        ['Key' => 'vanguard/backup_541_20261201000000.sql', 'LastModified' => new DateTimeResult('2026-12-01T00:00:00Z')],
        ['Key' => 'vanguard/pricing_backup_541_20261203000000.dump', 'LastModified' => new DateTimeResult('2026-12-03T00:00:00Z')],
        ['Key' => 'vanguard/backup_541_20261202000000.dump', 'LastModified' => new DateTimeResult('2026-12-02T00:00:00Z')],
        ['Key' => 'vanguard/backup_5410_20261204000000.dump', 'LastModified' => new DateTimeResult('2026-12-04T00:00:00Z')],
        ['Key' => 'vanguard/backup_54_20261205000000.dump', 'LastModified' => new DateTimeResult('2026-12-05T00:00:00Z')],
    ]]);

    expect($this->s3->listFiles('*backup_541_*'))->toBe([
        'vanguard/pricing_backup_541_20261203000000.dump',
        'vanguard/backup_541_20261202000000.dump',
        'vanguard/backup_541_20261201000000.sql',
    ]);
});

/**
 * Mock a remote file of the given size, read by byte ranges.
 */
function remoteFile(MockInterface $sftp, int $size, string $path = '/tmp/backup_1.dump'): void
{
    $sftp->shouldReceive('stat')->with($path)->andReturn(['size' => $size]);
    $sftp->shouldReceive('getLastError')->andReturn('')->byDefault();
}

it('streams a remote file to S3 part by part', function (): void {
    $sftp = Mockery::mock(SFTPInterface::class);
    $size = 2 * S3::MIN_PART_SIZE + 10;
    remoteFile($sftp, $size);

    $reads = [];
    $sftp->shouldReceive('get')->andReturnUsing(function (string $path, $local, int $offset, int $length) use (&$reads): string {
        $reads[] = [$offset, $length];

        return str_repeat('x', $length);
    });

    $this->s3Client->shouldReceive('createMultipartUpload')
        ->once()
        ->with(['Bucket' => 'test-bucket', 'Key' => 'vanguard/backup_1.dump'])
        ->andReturn(['UploadId' => 'upload-1']);
    $this->s3Client->shouldReceive('uploadPart')
        ->times(3)
        ->andReturnUsing(fn (array $args): array => ['ETag' => '"etag-' . $args['PartNumber'] . '"']);
    $this->s3Client->shouldReceive('completeMultipartUpload')
        ->once()
        ->with(Mockery::on(fn (array $args): bool => $args['UploadId'] === 'upload-1'
            && $args['Key'] === 'vanguard/backup_1.dump'
            && $args['MultipartUpload']['Parts'] === [
                ['PartNumber' => 1, 'ETag' => '"etag-1"'],
                ['PartNumber' => 2, 'ETag' => '"etag-2"'],
                ['PartNumber' => 3, 'ETag' => '"etag-3"'],
            ]));
    $this->s3Client->shouldNotReceive('abortMultipartUpload');

    expect($this->s3->streamFiles($sftp, '/tmp/backup_1.dump', 'backup_1.dump', '/vanguard', 3, 0))->toBeTrue()
        ->and($reads)->toBe([
            [0, S3::MIN_PART_SIZE],
            [S3::MIN_PART_SIZE, S3::MIN_PART_SIZE],
            [2 * S3::MIN_PART_SIZE, 10],
        ]);
});

it('retries a part that fails, then completes the upload', function (): void {
    $sftp = Mockery::mock(SFTPInterface::class);
    remoteFile($sftp, 100);
    $sftp->shouldReceive('get')->andReturn('short', str_repeat('y', 100));

    $this->s3Client->shouldReceive('createMultipartUpload')->andReturn(['UploadId' => 'upload-2']);
    $this->s3Client->shouldReceive('uploadPart')->once()->andReturn(['ETag' => '"etag"']);
    $this->s3Client->shouldReceive('completeMultipartUpload')->once();

    expect($this->s3->streamFiles($sftp, '/tmp/backup_1.dump', 'backup_1.dump', null, 3, 0))->toBeTrue();
});

it('sends each part from memory, without writing to the temporary directory', function (): void {
    $sftp = Mockery::mock(SFTPInterface::class);
    remoteFile($sftp, 100);
    $sftp->shouldReceive('get')->andReturn(str_repeat('a', 100));

    $this->s3Client->shouldReceive('createMultipartUpload')->once()->andReturn(['UploadId' => 'upload-4']);
    $this->s3Client->shouldReceive('uploadPart')
        ->once()
        ->with(Mockery::on(fn (array $args): bool => $args['Body'] instanceof StreamInterface
            && $args['Body']->getMetadata('uri') === 'php://memory'
            && (string) $args['Body'] === str_repeat('a', 100)))
        ->andReturn(['ETag' => '"etag"']);
    $this->s3Client->shouldReceive('completeMultipartUpload')->once();

    expect($this->s3->streamFiles($sftp, '/tmp/backup_1.dump', 'backup_1.dump', null, 1, 0))->toBeTrue();
});

it('aborts the upload when a part keeps failing', function (): void {
    $sftp = Mockery::mock(SFTPInterface::class);
    remoteFile($sftp, 100);
    $sftp->shouldReceive('get')->andReturn(str_repeat('z', 100));

    $this->s3Client->shouldReceive('createMultipartUpload')->andReturn(['UploadId' => 'upload-3']);
    $this->s3Client->shouldReceive('uploadPart')->times(2)->andThrow(new RuntimeException('Connection reset'));
    $this->s3Client->shouldNotReceive('completeMultipartUpload');
    $this->s3Client->shouldReceive('abortMultipartUpload')
        ->once()
        ->with(['Bucket' => 'test-bucket', 'Key' => 'backup_1.dump', 'UploadId' => 'upload-3']);

    expect($this->s3->streamFiles($sftp, '/tmp/backup_1.dump', 'backup_1.dump', null, 2, 0))->toBeFalse();
});

it('fails when the size of the remote file cannot be read', function (): void {
    $sftp = Mockery::mock(SFTPInterface::class);
    $sftp->shouldReceive('stat')->andReturn(false);
    $sftp->shouldReceive('getLastError')->andReturn('No such file');
    $this->s3Client->shouldNotReceive('createMultipartUpload');

    expect($this->s3->streamFiles($sftp, '/tmp/missing.dump', 'missing.dump'))->toBeFalse();
});

it('uploads an empty file in one request', function (): void {
    $sftp = Mockery::mock(SFTPInterface::class);
    remoteFile($sftp, 0);
    $this->s3Client->shouldReceive('putObject')->once()->with(['Bucket' => 'test-bucket', 'Key' => 'backup_1.dump', 'Body' => '']);
    $this->s3Client->shouldNotReceive('createMultipartUpload');

    expect($this->s3->streamFiles($sftp, '/tmp/backup_1.dump', 'backup_1.dump'))->toBeTrue();
});

it('sizes the parts to stay within the S3 part limit', function (int $fileSize, int $expected): void {
    expect($this->s3->partSize($fileSize))->toBe($expected);
})->with([
    'small file' => [1024, S3::MIN_PART_SIZE],
    '55 GB dump' => [55_254_460_287, S3::MIN_PART_SIZE],
    '500 GB dump' => [500 * 1024 ** 3, 52 * 1024 ** 2],
]);
