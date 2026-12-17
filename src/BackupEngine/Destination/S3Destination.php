<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use App\BackupEngine\Ssh\SftpClient;
use AsyncAws\S3\S3Client;
use AsyncAws\S3\ValueObject\AwsObject;
use AsyncAws\S3\ValueObject\CompletedMultipartUpload;
use AsyncAws\S3\ValueObject\CompletedPart;
use Psr\Log\LoggerInterface;

/**
 * Destination S3. Le fichier est lu par morceaux sur le serveur sauvegardé et envoyé en
 * « multipart upload » : il ne transite jamais en entier par la mémoire ni par le disque.
 *
 * Les réponses d'async-aws sont lues à la demande : resolve() force l'appel et lève
 * l'erreur éventuelle à cet endroit.
 */
final readonly class S3Destination implements Destination
{
    use TransferHelpers;

    public const int MIN_PART_SIZE = 16 * 1024 * 1024;
    public const int MAX_PARTS = 10000;

    public function __construct(
        private S3Client $client,
        private string $bucket,
        LoggerInterface $logger,
        int $retryDelaySeconds = 5,
        private int $attempts = 3,
    ) {
        $this->logger = $logger;
        $this->retryDelaySeconds = $retryDelaySeconds;
    }

    public function listFiles(string $pattern): array
    {
        $files = [];
        foreach ($this->client->listObjectsV2(['Bucket' => $this->bucket])->getContents() as $object) {
            if (self::matchesPattern((string) $object->getKey(), $pattern)) {
                $files[] = $object;
            }
        }
        usort($files, static fn (AwsObject $a, AwsObject $b): int => $b->getLastModified() <=> $a->getLastModified());

        return array_map(static fn (AwsObject $file): string => (string) $file->getKey(), $files);
    }

    public function deleteFile(string $filePath): void
    {
        $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $filePath])->resolve();
    }

    public function upload(SftpClient $source, string $remotePath, string $fileName, ?string $storagePath): bool
    {
        $fullPath = null !== $storagePath && '' !== $storagePath ? \sprintf('%s/%s', $storagePath, $fileName) : $fileName;
        $key = ltrim($fullPath, '/');
        $this->logger->info('Starting to stream file to S3.', ['remote_zip_path' => $remotePath, 'file_name' => $fileName, 'full_path' => $fullPath]);

        $stat = $source->stat($remotePath);
        $fileSize = \is_array($stat) && isset($stat['size']) && is_numeric($stat['size']) ? (int) $stat['size'] : -1;
        if ($fileSize < 0) {
            $this->logger->error('Unable to read the size of the remote file.', ['remote_path' => $remotePath, 'error' => $source->getLastError()]);

            return false;
        }
        if (0 === $fileSize) {
            $this->client->putObject(['Bucket' => $this->bucket, 'Key' => $key, 'Body' => ''])->resolve();

            return true;
        }

        $partSize = self::partSize($fileSize);
        $partCount = (int) ceil($fileSize / $partSize);
        $uploadId = (string) $this->client->createMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key])->getUploadId();
        $this->logger->info('Multipart upload to S3 started.', ['key' => $key, 'file_size' => $fileSize, 'part_size' => $partSize, 'parts' => $partCount]);
        $parts = [];
        try {
            for ($partNumber = 1; $partNumber <= $partCount; ++$partNumber) {
                $offset = ($partNumber - 1) * $partSize;
                $parts[] = new CompletedPart([
                    'PartNumber' => $partNumber,
                    'ETag' => $this->uploadPart($source, $remotePath, $key, $uploadId, $partNumber, $offset, min($partSize, $fileSize - $offset)),
                ]);
            }
            $this->client->completeMultipartUpload([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'MultipartUpload' => new CompletedMultipartUpload(['Parts' => $parts]),
            ])->resolve();
        } catch (\Throwable $throwable) {
            $this->logger->error('Multipart upload to S3 failed, aborting it.', ['key' => $key, 'error' => $throwable->getMessage()]);
            try {
                $this->client->abortMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId])->resolve();
            } catch (\Throwable $abortError) {
                $this->logger->warning('Aborting the multipart upload to S3 failed.', ['key' => $key, 'error' => $abortError->getMessage()]);
            }

            return false;
        }
        $this->logger->info('File successfully streamed to S3.', ['file_name' => $key]);

        return true;
    }

    /**
     * 16 Mio au moins, et assez grand pour rester sous la limite de 10 000 parties d'S3.
     */
    public static function partSize(int $fileSize): int
    {
        $needed = (int) ceil($fileSize / self::MAX_PARTS);
        if ($needed <= self::MIN_PART_SIZE) {
            return self::MIN_PART_SIZE;
        }

        return (int) (ceil($needed / 1048576) * 1048576);
    }

    private function uploadPart(SftpClient $source, string $remotePath, string $key, string $uploadId, int $partNumber, int $offset, int $length): string
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                $body = $source->get($remotePath, false, $offset, $length);
                if (!\is_string($body) || \strlen($body) !== $length) {
                    throw new \RuntimeException(\sprintf('Read %s bytes of the remote file at offset %d instead of %d: %s', \is_string($body) ? (string) \strlen($body) : 'no', $offset, $length, $source->getLastError()));
                }
                $result = $this->client->uploadPart([
                    'Bucket' => $this->bucket,
                    'Key' => $key,
                    'UploadId' => $uploadId,
                    'PartNumber' => $partNumber,
                    'Body' => $body,
                ]);

                return (string) $result->getEtag();
            } catch (\Throwable $throwable) {
                if ($attempt >= $this->attempts) {
                    throw new \RuntimeException(\sprintf('Part %d failed after %d attempts: %s', $partNumber, $this->attempts, $throwable->getMessage()), 0, $throwable);
                }
                $this->logger->warning('Uploading a part to S3 failed, retrying.', ['key' => $key, 'part' => $partNumber, 'attempt' => $attempt, 'error' => $throwable->getMessage()]);
                if ($this->retryDelaySeconds > 0) {
                    sleep($this->retryDelaySeconds);
                }
            }
        }
    }
}
