<?php

declare(strict_types=1);

namespace App\LaravelImport\Step;

use App\LaravelImport\ImportStep;
use App\Security\Encryption\EncryptionException;
use App\Security\Encryption\LaravelEncrypter;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Vérifie que tous les secrets en base se déchiffrent avec LARAVEL_APP_KEY.
 *
 * Symfony garde le format de chiffrement de Laravel : rien n'est rechiffré. Seule
 * exception : remote_servers.database_password, que d'anciennes versions de Laravel ont
 * pu laisser en clair. Ces valeurs sont chiffrées, ce que Laravel sait aussi lire.
 */
#[AsTaggedItem(priority: 100)]
final readonly class EncryptedColumnsStep implements ImportStep
{
    /** @var array<string, list<string>> */
    private const array COLUMNS = [
        'backup_destinations' => ['s3_access_key', 's3_secret_key', 's3_bucket_name', 'custom_s3_endpoint'],
        'backup_tasks' => ['encryption_password'],
        'remote_servers' => ['database_password'],
        'two_factor_authentications' => ['shared_secret', 'recovery_codes'],
    ];

    public function __construct(
        private Connection $connection,
        private LaravelEncrypter $encrypter,
    ) {
    }

    public function getDescription(): string
    {
        return 'Secrets chiffrés (format Laravel, clé LARAVEL_APP_KEY)';
    }

    public function run(SymfonyStyle $io, bool $dryRun): array
    {
        $errors = [];
        $rows = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $checked = 0;
                $encryptedNow = 0;
                $values = $this->connection->fetchAllKeyValue(\sprintf('SELECT id, %1$s FROM %2$s WHERE %1$s IS NOT NULL ORDER BY id', $column, $table));
                foreach ($values as $id => $value) {
                    $value = (string) $value;
                    if ('database_password' === $column && !$this->encrypter->looksEncrypted($value)) {
                        if (!$dryRun) {
                            $this->connection->update($table, [$column => $this->encrypter->encryptString($value)], ['id' => $id]);
                        }
                        ++$encryptedNow;
                        continue;
                    }
                    try {
                        $this->encrypter->decryptString($value);
                        ++$checked;
                    } catch (EncryptionException $e) {
                        $errors[] = \sprintf('%s.%s, id %s : %s', $table, $column, $id, $e->getMessage());
                    }
                }
                $rows[] = [$table.'.'.$column, \count($values), $checked, $encryptedNow];
            }
        }
        $io->table(['Colonne', 'Valeurs', 'Déchiffrées', 'En clair, chiffrées'], $rows);

        return $errors;
    }
}
