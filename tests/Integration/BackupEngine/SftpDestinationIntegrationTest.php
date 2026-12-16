<?php

declare(strict_types=1);

namespace App\Tests\Integration\BackupEngine;

use App\BackupEngine\Destination\SftpDestination;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Envoi par morceaux avec phpseclib, du conteneur backup-target au conteneur SFTP.
 */
final class SftpDestinationIntegrationTest extends TestCase
{
    public function testItStreamsAFileLargerThanAChunk(): void
    {
        DockerServices::skipUnlessAvailable($this);
        $connector = DockerServices::connector();
        $source = $connector->connect(DockerServices::HOST, DockerServices::TARGET_PORT, 'vanguard', 30);
        $target = $connector->connect(DockerServices::HOST, DockerServices::SFTP_PORT, 'vanguard', 30);
        $name = 'stream'.bin2hex(random_bytes(4)).'.bin';
        $source->exec('head -c 10485760 /dev/urandom > /tmp/'.$name);

        try {
            $destination = new SftpDestination($target, '/upload', null, new NullLogger(), 0);

            self::assertTrue($destination->upload($source, '/tmp/'.$name, $name, null));

            $sent = $target->get('/upload/'.$name);
            self::assertIsString($sent);
            self::assertSame(10485760, \strlen($sent));
            self::assertSame(trim((string) $source->exec('sha256sum /tmp/'.$name.' | cut -d" " -f1')), hash('sha256', $sent));
        } finally {
            $source->exec('rm -f /tmp/'.$name);
            $target->delete('/upload/'.$name, false);
        }
    }
}
