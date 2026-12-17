<?php

declare(strict_types=1);

namespace App\Tests\Unit\BackupEngine\Destination;

use App\BackupEngine\Destination\S3Destination;
use App\Tests\Unit\BackupEngine\Fake\FakeSftpClient;
use AsyncAws\Core\Credentials\ConfigurationProvider;
use AsyncAws\S3\S3Client;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Tests Laravel : tests/Unit/Services/Backup/Destinations/S3Test.php.
 */
final class S3DestinationTest extends TestCase
{
    /** @var list<MockResponse> */
    private array $responses = [];

    /** @var list<array{method: string, url: string, body: string}> */
    private array $requests = [];

    private FakeSftpClient $source;

    protected function setUp(): void
    {
        $this->source = new FakeSftpClient();
        $this->source->files['/tmp/backup.zip'] = 'archive';
    }

    public function testItStreamsTheRemoteFilePartByPart(): void
    {
        $this->queue($this->xml('<InitiateMultipartUploadResult><UploadId>u1</UploadId></InitiateMultipartUploadResult>'), new MockResponse('', ['response_headers' => ['ETag' => '"e1"']]), $this->xml('<CompleteMultipartUploadResult/>'));

        self::assertTrue($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', '/site'));

        self::assertSame(['CreateMultipartUpload', 'UploadPart', 'CompleteMultipartUpload'], $this->names());
        self::assertStringStartsWith('https://bucket.s3.us-east-1.amazonaws.com/site/backup.zip?', $this->requests[0]['url']);
        self::assertSame('archive', $this->requests[1]['body']);
        self::assertStringContainsString('<Part><ETag>"e1"</ETag><PartNumber>1</PartNumber></Part>', $this->requests[2]['body']);
    }

    public function testItRetriesAPartThatFails(): void
    {
        $this->queue($this->xml('<InitiateMultipartUploadResult><UploadId>u1</UploadId></InitiateMultipartUploadResult>'), $this->error(), new MockResponse('', ['response_headers' => ['ETag' => '"e1"']]), $this->xml('<CompleteMultipartUploadResult/>'));

        self::assertTrue($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        self::assertSame(['CreateMultipartUpload', 'UploadPart', 'UploadPart', 'CompleteMultipartUpload'], $this->names());
    }

    public function testItAbortsTheUploadWhenAPartKeepsFailing(): void
    {
        $this->queue($this->xml('<InitiateMultipartUploadResult><UploadId>u1</UploadId></InitiateMultipartUploadResult>'), $this->error(), $this->error(), $this->error(), new MockResponse('', ['http_code' => 204]));

        self::assertFalse($this->destination()->upload($this->source, '/tmp/backup.zip', 'backup.zip', null));
        $names = $this->names();
        self::assertSame('AbortMultipartUpload', $names[\count($names) - 1]);
    }

    public function testItFailsWhenTheSizeCannotBeRead(): void
    {
        self::assertFalse($this->destination()->upload($this->source, '/tmp/missing.zip', 'backup.zip', null));
        self::assertSame([], $this->requests);
    }

    public function testItUploadsAnEmptyFileInOneRequest(): void
    {
        $this->source->files['/tmp/backup.zip'] = '';
        $this->queue(new MockResponse(''));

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
        $this->queue($this->xml('<ListBucketResult><IsTruncated>false</IsTruncated>'
            .'<Contents><Key>site/backup_7_1.zip</Key><LastModified>2026-01-01T00:00:00.000Z</LastModified></Contents>'
            .'<Contents><Key>site/nightly_backup_7_3.zip</Key><LastModified>2026-01-03T00:00:00.000Z</LastModified></Contents>'
            .'<Contents><Key>site/backup_70_2.zip</Key><LastModified>2026-01-02T00:00:00.000Z</LastModified></Contents>'
            .'</ListBucketResult>'));

        self::assertSame(['site/nightly_backup_7_3.zip', 'site/backup_7_1.zip'], $this->destination()->listFiles('*backup_7_*.zip'));
    }

    /**
     * Laravel lisait une seule page (1 000 objets) : les pages suivantes sont lues aussi.
     */
    public function testItListsEveryPage(): void
    {
        $this->queue(
            $this->xml('<ListBucketResult><IsTruncated>true</IsTruncated><NextContinuationToken>t2</NextContinuationToken><Contents><Key>backup_7_1.zip</Key><LastModified>2026-01-01T00:00:00.000Z</LastModified></Contents></ListBucketResult>'),
            $this->xml('<ListBucketResult><IsTruncated>false</IsTruncated><Contents><Key>backup_7_2.zip</Key><LastModified>2026-01-02T00:00:00.000Z</LastModified></Contents></ListBucketResult>'),
        );

        self::assertSame(['backup_7_2.zip', 'backup_7_1.zip'], $this->destination()->listFiles('backup_7_*.zip'));
        self::assertStringContainsString('continuation-token=t2', $this->requests[1]['url']);
    }

    public function testItDeletesAFile(): void
    {
        $this->queue(new MockResponse('', ['http_code' => 204]));

        $this->destination()->deleteFile('site/backup.zip');

        self::assertSame('DELETE', $this->requests[0]['method']);
        self::assertSame('https://bucket.s3.us-east-1.amazonaws.com/site/backup.zip', $this->requests[0]['url']);
    }

    private function destination(): S3Destination
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = $options['body'] ?? '';
            if ($body instanceof \Closure) {
                $chunks = '';
                while ('' !== $chunk = $body(16384)) {
                    $chunks .= $chunk;
                }
                $body = $chunks;
            }
            $this->requests[] = ['method' => $method, 'url' => $url, 'body' => \is_string($body) ? $body : ''];

            return array_shift($this->responses) ?? throw new \LogicException('Unexpected request: '.$method.' '.$url);
        });
        $client = new S3Client(['region' => 'us-east-1', 'accessKeyId' => 'key', 'accessKeySecret' => 'secret'], new ConfigurationProvider(), $httpClient);

        return new S3Destination($client, 'bucket', new NullLogger(), 0);
    }

    private function queue(MockResponse ...$responses): void
    {
        array_push($this->responses, ...$responses);
    }

    private function xml(string $body): MockResponse
    {
        return new MockResponse('<?xml version="1.0" encoding="UTF-8"?>'.$body, ['response_headers' => ['Content-Type' => 'application/xml']]);
    }

    /**
     * Erreur définitive : async-aws relance d'elle-même les erreurs 5xx.
     */
    private function error(): MockResponse
    {
        return new MockResponse('<?xml version="1.0" encoding="UTF-8"?><Error><Code>AccessDenied</Code><Message>Access Denied</Message></Error>', ['http_code' => 403]);
    }

    /**
     * Nom de l'opération S3, déduit de la méthode et de la requête.
     *
     * @return list<string>
     */
    private function names(): array
    {
        return array_map(static function (array $request): string {
            $query = (string) parse_url($request['url'], \PHP_URL_QUERY);

            return match (true) {
                'POST' === $request['method'] && str_contains($query, 'uploads') => 'CreateMultipartUpload',
                'POST' === $request['method'] => 'CompleteMultipartUpload',
                'PUT' === $request['method'] && str_contains($query, 'partNumber') => 'UploadPart',
                'PUT' === $request['method'] => 'PutObject',
                'DELETE' === $request['method'] && str_contains($query, 'uploadId') => 'AbortMultipartUpload',
                'DELETE' === $request['method'] => 'DeleteObject',
                default => $request['method'],
            };
        }, $this->requests);
    }
}
