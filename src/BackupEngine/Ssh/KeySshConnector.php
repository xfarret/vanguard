<?php

declare(strict_types=1);

namespace App\BackupEngine\Ssh;

use App\BackupEngine\Exception\SshConnectionException;
use phpseclib3\Crypt\Common\PrivateKey;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;

/**
 * Connexion par la clé privée de Vanguard (storage/app/ssh/key dans Laravel), protégée par
 * une phrase secrète obligatoire (SSH_PASSPHRASE).
 *
 * La clé déchiffrée est gardée pour les connexions suivantes : phpseclib dérive la phrase
 * secrète d'une clé au format OpenSSH par bcrypt_pbkdf en PHP, soit environ 15 secondes
 * pour une clé RSA 4096 (mesuré avec phpseclib 3.0.59 et PHP 8.5). Laravel payait ce coût
 * à chaque connexion.
 */
final class KeySshConnector implements SshConnector
{
    private ?PrivateKey $privateKey = null;

    public function __construct(
        private readonly string $privateKeyPath,
        #[\SensitiveParameter]
        private readonly string $passphrase,
    ) {
    }

    public function connect(string $host, int $port, string $username, int $timeout): SftpClient
    {
        try {
            $sftp = new SFTP($host, $port, $timeout);
            $loggedIn = $sftp->login($username, $this->privateKey());
        } catch (SshConnectionException $exception) {
            throw $exception;
        } catch (\Throwable $throwable) {
            throw new SshConnectionException(\sprintf('Unable to connect to %s:%d: %s', $host, $port, $throwable->getMessage()), 0, $throwable);
        }
        if (!$loggedIn) {
            throw new SshConnectionException('SSH Login failed: '.$sftp->getLastError());
        }

        return new PhpseclibSftpClient($sftp);
    }

    private function privateKey(): PrivateKey
    {
        if ($this->privateKey instanceof \phpseclib3\Crypt\Common\PrivateKey) {
            return $this->privateKey;
        }
        if ('' === $this->passphrase) {
            throw new SshConnectionException('The SSH passphrase is not set in the configuration.');
        }
        $contents = @file_get_contents($this->privateKeyPath);
        if (false === $contents) {
            throw new SshConnectionException('Unable to read SSH private key from: '.$this->privateKeyPath);
        }
        $key = PublicKeyLoader::load($contents, $this->passphrase);
        if (!$key instanceof PrivateKey) {
            throw new SshConnectionException('The SSH key is not a private key: '.$this->privateKeyPath);
        }

        return $this->privateKey = $key;
    }
}
