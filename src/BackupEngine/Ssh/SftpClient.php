<?php

declare(strict_types=1);

namespace App\BackupEngine\Ssh;

/**
 * Connexion SSH/SFTP ouverte sur un serveur. Même contrat que SFTPInterface dans Laravel,
 * pour pouvoir remplacer phpseclib par un faux dans les tests.
 */
interface SftpClient
{
    public function exec(string $command): string|false;

    public function getLastError(): string;

    public function setTimeout(int $timeout): void;

    /**
     * La dernière commande a été interrompue par le délai de setTimeout().
     */
    public function isTimeout(): bool;

    public function isConnected(): bool;

    public function put(string $remoteFile, string $data): bool;

    /**
     * Écrit le fichier au fil de l'eau : $source reçoit le nombre d'octets attendus et rend
     * le paquet suivant, ou null à la fin du fichier.
     *
     * @param \Closure(int): ?string $source
     */
    public function putFromCallback(string $remoteFile, \Closure $source): bool;

    /**
     * @param string|false $localFile chemin où écrire le fichier, ou false pour le renvoyer
     */
    public function get(string $remoteFile, string|false $localFile = false, int $offset = 0, int $length = -1): string|bool;

    public function delete(string $path, bool $recursive = true): bool;

    public function mkdir(string $dir, int $mode = -1, bool $recursive = false): bool;

    /**
     * @return array<string, mixed>|false
     */
    public function stat(string $filename): array|false;

    /**
     * @return array<string, array<string, mixed>>|false
     */
    public function rawlist(string $dir): array|false;
}
