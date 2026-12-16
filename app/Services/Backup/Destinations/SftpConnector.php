<?php

declare(strict_types=1);

namespace App\Services\Backup\Destinations;

use App\Exceptions\SFTPConnectionException;
use App\Models\BackupDestination;
use App\Services\Backup\Adapters\SFTPAdapter;
use App\Services\Backup\Contracts\SFTPInterface;
use Closure;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\Common\PrivateKey;
use phpseclib3\Crypt\PublicKeyLoader;
use Throwable;

/**
 * Opens the SSH session to an SFTP backup destination.
 *
 * Vanguard logs in with its own SSH key, the one it already uses for remote
 * servers: its public key must be in the destination user's authorized_keys.
 */
class SftpConnector
{
    /**
     * @var Closure(string, int, int): SFTPInterface
     */
    private readonly Closure $sftpFactory;

    /**
     * @param  callable(string, int, int): SFTPInterface|null  $sftpFactory  Creates the SFTP client (host, port, timeout)
     */
    public function __construct(?callable $sftpFactory = null)
    {
        $this->sftpFactory = $sftpFactory !== null
            ? $sftpFactory(...)
            : fn (string $host, int $port, int $timeout): SFTPInterface => new SFTPAdapter($host, $port, $timeout);
    }

    /**
     * Connect and log in to the SFTP destination.
     *
     * @throws SFTPConnectionException If the destination is not an SFTP one, or the connection or login fails
     */
    public function connect(BackupDestination $backupDestination, int $timeout = 120): SFTPInterface
    {
        if (! $backupDestination->isSftpConnection()) {
            throw new SFTPConnectionException('Backup destination is not an SFTP connection.');
        }

        $host = (string) $backupDestination->getAttribute('sftp_host');
        $port = $backupDestination->sftpPort();
        $username = (string) $backupDestination->getAttribute('sftp_username');

        try {
            /** @var PrivateKey $privateKey */
            $privateKey = PublicKeyLoader::load(get_ssh_private_key(), config('app.ssh.passphrase'));

            $sftp = ($this->sftpFactory)($host, $port, $timeout);
            $loggedIn = $sftp->login($username, $privateKey);
        } catch (Throwable $throwable) {
            Log::error('[SFTP destination] Connection failed.', ['host' => $host, 'port' => $port, 'error' => $throwable->getMessage()]);

            throw new SFTPConnectionException(sprintf('Unable to connect to SFTP destination %s:%d: %s', $host, $port, $throwable->getMessage()), 0, $throwable);
        }

        if (! $loggedIn) {
            $error = $sftp->getLastError();
            Log::error('[SFTP destination] Login failed.', ['host' => $host, 'port' => $port, 'username' => $username, 'error' => $error]);

            throw new SFTPConnectionException(sprintf('SSH login to SFTP destination %s@%s:%d failed. Check that the Vanguard public key is in the authorized_keys of this user.', $username, $host, $port));
        }

        Log::info('[SFTP destination] Connected.', ['host' => $host, 'port' => $port]);

        return $sftp;
    }
}
