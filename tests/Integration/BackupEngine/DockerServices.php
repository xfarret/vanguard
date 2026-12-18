<?php

declare(strict_types=1);

namespace App\Tests\Integration\BackupEngine;

use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Model\ServerSettings;
use App\BackupEngine\Ssh\KeySshConnector;
use PHPUnit\Framework\TestCase;

/**
 * Services Docker de compose.override.yaml utilisés par les tests d'intégration du moteur.
 * Sans eux (en CI par exemple), les tests sont ignorés.
 */
final class DockerServices
{
    public const string HOST = '127.0.0.1';
    public const int TARGET_PORT = 2223;
    public const int SFTP_PORT = 2222;
    public const int GARAGE_PORT = 3900;

    public static function skipUnlessAvailable(TestCase $test): void
    {
        if (!is_readable(self::privateKeyPath())) {
            $test->markTestSkipped('Clé SSH absente ou illisible : symfony console vanguard:generate-ssh-key');
        }
        foreach ([self::TARGET_PORT, self::SFTP_PORT, self::GARAGE_PORT] as $port) {
            $socket = @fsockopen(self::HOST, $port, $errno, $error, 1);
            if (false === $socket) {
                $test->markTestSkipped(\sprintf('Service Docker absent sur le port %d : docker compose up -d --wait', $port));
            }
            fclose($socket);
        }
    }

    public static function privateKeyPath(): string
    {
        return \dirname(__DIR__, 3).'/var/ssh/key';
    }

    /**
     * Un seul connecteur pour tous les tests : il garde la clé déchiffrée, dont le
     * chargement prend une quinzaine de secondes (bcrypt_pbkdf en PHP).
     */
    public static function connector(): KeySshConnector
    {
        static $connector = null;
        $passphrase = $_SERVER['SSH_PASSPHRASE'] ?? '';

        return $connector ??= new KeySshConnector(self::privateKeyPath(), \is_string($passphrase) ? $passphrase : '');
    }

    public static function target(): ServerSettings
    {
        return new ServerSettings(self::HOST, self::TARGET_PORT, 'vanguard');
    }

    public static function garage(): DestinationSettings
    {
        // Identifiants créés par docker/garage/init.sh
        return new DestinationSettings(
            type: DestinationSettings::TYPE_CUSTOM_S3,
            label: 'Garage',
            s3AccessKey: 'GK0123456789abcdef01234567',
            s3SecretKey: '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
            s3BucketName: 'vanguard-backups',
            s3Region: 'garage',
            s3Endpoint: 'http://'.self::HOST.':'.self::GARAGE_PORT,
            s3PathStyleEndpoint: true,
        );
    }

    public static function sftp(): DestinationSettings
    {
        return new DestinationSettings(
            type: DestinationSettings::TYPE_SFTP,
            label: 'SFTP',
            sftpHost: self::HOST,
            sftpPort: self::SFTP_PORT,
            sftpUsername: 'vanguard',
            sftpPath: '/upload',
        );
    }

    public static function local(): DestinationSettings
    {
        return new DestinationSettings(DestinationSettings::TYPE_LOCAL, 'Disque');
    }
}
