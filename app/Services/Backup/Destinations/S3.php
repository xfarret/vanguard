<?php

declare(strict_types=1);

namespace App\Services\Backup\Destinations;

use App\Services\Backup\Contracts\SFTPInterface;
use App\Services\Backup\Destinations\Contracts\BackupDestinationInterface;
use App\Services\Backup\Traits\BackupHelpers;
use Aws\Api\DateTimeResult;
use Aws\S3\S3Client;
use DateTime;
use DateTimeInterface;
use Exception;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Override;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/**
 * S3 Backup Destination
 *
 * This class implements the BackupDestinationInterface for managing backups on Amazon S3.
 * It provides functionality for listing, deleting, and streaming files to S3 storage.
 */
class S3 implements BackupDestinationInterface
{
    use BackupHelpers;

    /**
     * The smallest part sent in a multipart upload (S3 requires 5 MiB, except for the last part).
     */
    public const int MIN_PART_SIZE = 16 * 1024 * 1024;

    /**
     * The most parts S3 accepts in one multipart upload.
     */
    public const int MAX_PARTS = 10000;

    /**
     * Constructor for S3 backup destination.
     *
     * @param  S3Client  $s3Client  The S3 client for AWS operations
     * @param  string  $bucketName  The name of the S3 bucket to use
     */
    public function __construct(
        protected S3Client $s3Client,
        protected string $bucketName
    ) {}

    /**
     * List files in the S3 bucket matching the given pattern.
     *
     * @param  string  $pattern  The pattern to match files against
     * @return array<string> An array of file keys matching the pattern
     */
    #[Override]
    public function listFiles(string $pattern): array
    {
        $result = $this->s3Client->listObjects([
            'Bucket' => $this->bucketName,
        ]);

        return $this->filterAndSortFiles($result['Contents'] ?? [], $pattern);
    }

    /**
     * Delete a file from the S3 bucket.
     *
     * @param  string  $filePath  The key of the file to delete
     */
    #[Override]
    public function deleteFile(string $filePath): void
    {
        $this->s3Client->deleteObject([
            'Bucket' => $this->bucketName,
            'Key' => $filePath,
        ]);
    }

    /**
     * Stream a remote file to the S3 bucket.
     *
     * The file is read from the remote server in parts, each sent as one part
     * of a multipart upload: nothing is written on the Vanguard server and
     * only one part is held in memory at a time.
     *
     * @param  SFTPInterface  $sftp  The SFTP interface to read the remote file with
     * @param  string  $remoteZipPath  The path of the remote file
     * @param  string  $fileName  The name of the file being transferred
     * @param  string|null  $storagePath  The storage path within the S3 bucket
     * @param  int  $retries  The number of attempts for each part (default: 3)
     * @param  int  $delay  The delay between attempts in seconds (default: 5)
     * @return bool True if the file was successfully streamed, false otherwise
     */
    #[Override]
    public function streamFiles(
        SFTPInterface $sftp,
        string $remoteZipPath,
        string $fileName,
        ?string $storagePath = null,
        int $retries = 3,
        int $delay = 5
    ): bool {
        $fullPath = $this->getFullPath($fileName, $storagePath);

        $this->logStartStreaming($remoteZipPath, $fileName, $fullPath);

        return $this->performFileStreaming($sftp, $remoteZipPath, $this->objectKey($fullPath), max(1, $retries), $delay);
    }

    /**
     * Get the full path (key) for a file in the S3 bucket.
     *
     * @param  string  $fileName  The name of the file
     * @param  string|null  $storagePath  An optional storage path within the bucket
     * @return string The full path (key) to the file in S3
     */
    public function getFullPath(string $fileName, ?string $storagePath): string
    {
        return $storagePath ? sprintf('%s/%s', $storagePath, $fileName) : $fileName;
    }

    /**
     * Log the start of file streaming to S3.
     *
     * @param  string  $remoteZipPath  The path of the remote zip file
     * @param  string  $fileName  The name of the file being streamed
     * @param  string  $fullPath  The full path (key) of the file in S3
     */
    public function logStartStreaming(string $remoteZipPath, string $fileName, string $fullPath): void
    {
        Log::info('Starting to stream file to S3.', [
            'remote_zip_path' => $remoteZipPath,
            'file_name' => $fileName,
            'full_path' => $fullPath,
        ]);
    }

    /**
     * Log successful file streaming to S3.
     *
     * @param  string  $fullPath  The full path (key) of the streamed file in S3
     */
    public function logSuccessfulStreaming(string $fullPath): void
    {
        Log::info('File successfully streamed to S3.', ['file_name' => $fullPath]);
    }

    /**
     * The size of each uploaded part: at least 16 MiB, and large enough to
     * stay within the 10,000 parts S3 allows for one upload.
     */
    public function partSize(int $fileSize): int
    {
        $minimum = self::MIN_PART_SIZE;
        $needed = (int) ceil($fileSize / self::MAX_PARTS);

        if ($needed <= $minimum) {
            return $minimum;
        }

        // Round up to a whole MiB.
        return (int) (ceil($needed / 1048576) * 1048576);
    }

    /**
     * Filter and sort files based on a pattern.
     *
     * @param  array<int, array{Key: string, LastModified: DateTimeResult}>  $contents  The array of file contents from S3
     * @param  string  $pattern  The pattern to filter files
     * @return array<string> Filtered and sorted array of file keys
     */
    private function filterAndSortFiles(array $contents, string $pattern): array
    {
        return Collection::make($contents)
            ->filter(fn (array $file): bool => $this->matchesPattern($file['Key'], $pattern))
            ->sortByDesc(fn (array $file): DateTime => $this->getLastModifiedDateTime($file))
            ->map(fn (array $file): string => $file['Key'])
            ->values()
            ->all();
    }

    /**
     * Get the last modified DateTime of a file.
     *
     * @param  array{LastModified: DateTimeResult}  $file  The file information from S3
     * @return DateTime The last modified DateTime of the file
     *
     * @throws Exception If unable to create DateTime object
     */
    private function getLastModifiedDateTime(array $file): DateTime
    {
        $dateTimeString = $file['LastModified']->format(DateTimeInterface::ATOM);

        return new DateTime($dateTimeString);
    }

    /**
     * The object key for a path: S3 keys do not start with a slash.
     */
    private function objectKey(string $fullPath): string
    {
        return ltrim($fullPath, '/');
    }

    /**
     * Upload the remote file part by part, aborting the upload on failure.
     */
    private function performFileStreaming(SFTPInterface $sftp, string $remotePath, string $key, int $attempts, int $delay): bool
    {
        $stat = $sftp->stat($remotePath);
        $fileSize = is_array($stat) && isset($stat['size']) ? (int) $stat['size'] : -1;

        if ($fileSize < 0) {
            Log::error('Unable to read the size of the remote file.', ['remote_path' => $remotePath, 'error' => $sftp->getLastError()]);

            return false;
        }

        if ($fileSize === 0) {
            $this->s3Client->putObject(['Bucket' => $this->bucketName, 'Key' => $key, 'Body' => '']);
            $this->logSuccessfulStreaming($key);

            return true;
        }

        $partSize = $this->partSize($fileSize);
        $partCount = (int) ceil($fileSize / $partSize);

        $upload = $this->s3Client->createMultipartUpload(['Bucket' => $this->bucketName, 'Key' => $key]);
        $uploadId = (string) $upload['UploadId'];

        Log::info('Multipart upload to S3 started.', [
            'key' => $key,
            'file_size' => $fileSize,
            'part_size' => $partSize,
            'parts' => $partCount,
        ]);

        $parts = [];
        $loggedDecile = 0;

        try {
            for ($partNumber = 1; $partNumber <= $partCount; $partNumber++) {
                $offset = ($partNumber - 1) * $partSize;
                $length = min($partSize, $fileSize - $offset);

                $parts[] = [
                    'PartNumber' => $partNumber,
                    'ETag' => $this->uploadPart($sftp, $remotePath, $key, $uploadId, $partNumber, $offset, $length, $attempts, $delay),
                ];

                $decile = intdiv($partNumber * 10, $partCount);

                if ($decile > $loggedDecile && $partNumber < $partCount) {
                    $loggedDecile = $decile;
                    Log::info('Multipart upload to S3 in progress.', ['key' => $key, 'progress' => ($decile * 10) . '%']);
                }
            }

            $this->s3Client->completeMultipartUpload([
                'Bucket' => $this->bucketName,
                'Key' => $key,
                'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => $parts],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Multipart upload to S3 failed, aborting it.', ['key' => $key, 'error' => $throwable->getMessage()]);
            $this->abortUpload($key, $uploadId);

            return false;
        }

        $this->logSuccessfulStreaming($key);

        return true;
    }

    /**
     * Wrap a part in a stream kept in memory.
     *
     * Given a string, the AWS SDK buffers it in php://temp, which spills to
     * the system temporary directory beyond 2 MiB: every part would be
     * written to disk, and a full /tmp makes the upload fail.
     */
    private function memoryStream(string $body): StreamInterface
    {
        $resource = fopen('php://memory', 'r+b');

        if ($resource === false) {
            throw new RuntimeException('Failed to open a memory stream for the part.');
        }

        fwrite($resource, $body);
        rewind($resource);

        return Utils::streamFor($resource);
    }

    /**
     * Read one part of the remote file and upload it, with retries.
     *
     * @return string The ETag of the uploaded part
     *
     * @throws RuntimeException If the part still fails after the last attempt
     */
    private function uploadPart(
        SFTPInterface $sftp,
        string $remotePath,
        string $key,
        string $uploadId,
        int $partNumber,
        int $offset,
        int $length,
        int $attempts,
        int $delay
    ): string {
        for ($attempt = 1; ; $attempt++) {
            try {
                $body = $sftp->get($remotePath, false, $offset, $length);

                if (! is_string($body) || strlen($body) !== $length) {
                    throw new RuntimeException(sprintf(
                        'Read %s bytes of the remote file at offset %d instead of %d: %s',
                        is_string($body) ? (string) strlen($body) : 'no',
                        $offset,
                        $length,
                        $sftp->getLastError()
                    ));
                }

                $result = $this->s3Client->uploadPart([
                    'Bucket' => $this->bucketName,
                    'Key' => $key,
                    'UploadId' => $uploadId,
                    'PartNumber' => $partNumber,
                    'Body' => $this->memoryStream($body),
                ]);

                unset($body);

                return (string) $result['ETag'];
            } catch (Throwable $throwable) {
                if ($attempt >= $attempts) {
                    throw new RuntimeException(sprintf('Part %d failed after %d attempts: %s', $partNumber, $attempts, $throwable->getMessage()), 0, $throwable);
                }

                Log::warning('Uploading a part to S3 failed, retrying.', [
                    'key' => $key,
                    'part' => $partNumber,
                    'attempt' => $attempt,
                    'error' => $throwable->getMessage(),
                ]);

                if ($delay > 0) {
                    sleep($delay);
                }
            }
        }
    }

    /**
     * Abort a multipart upload, so that its parts do not stay billed in the bucket.
     */
    private function abortUpload(string $key, string $uploadId): void
    {
        try {
            $this->s3Client->abortMultipartUpload(['Bucket' => $this->bucketName, 'Key' => $key, 'UploadId' => $uploadId]);
        } catch (Throwable $throwable) {
            Log::warning('Aborting the multipart upload to S3 failed.', ['key' => $key, 'upload_id' => $uploadId, 'error' => $throwable->getMessage()]);
        }
    }
}
