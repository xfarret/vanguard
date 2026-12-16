<?php

declare(strict_types=1);

namespace App\BackupEngine\Ssh;

use App\BackupEngine\Exception\SshConnectionException;

/**
 * Ouvre une connexion SSH authentifiée par la clé de Vanguard.
 */
interface SshConnector
{
    /**
     * @throws SshConnectionException
     */
    public function connect(string $host, int $port, string $username, int $timeout): SftpClient;
}
