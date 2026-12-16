<?php

declare(strict_types=1);

namespace App\LaravelImport\Step;

use App\LaravelImport\ImportStep;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * Retire les données sensibles de l'historique d'audit hérité de Laravel.
 *
 * Le paquet d'audit de Laravel enregistrait les valeurs brutes : hachés de mot de passe,
 * secrets chiffrés, jetons. Leurs valeurs sont remplacées par « [encrypted] », le marqueur
 * que la page d'audit de Laravel affiche déjà : l'historique montre toujours quel champ a
 * changé. Clés traitées à la racine du contexte (création, suppression) et dans
 * « old » / « new » (modification).
 */
#[AsTaggedItem(priority: 80)]
final readonly class AuditLogPurgeStep implements ImportStep
{
    public const string MASK = '[encrypted]';

    public const array SENSITIVE_KEYS = [
        'password',
        'remember_token',
        'two_factor_verified_token',
        's3_access_key',
        's3_secret_key',
        's3_bucket_name',
        'custom_s3_endpoint',
        'encryption_password',
        'database_password',
        'webhook_token',
    ];

    public function __construct(private Connection $connection)
    {
    }

    public function getDescription(): string
    {
        return 'Données sensibles de l\'historique d\'audit';
    }

    public function run(SymfonyStyle $io, bool $dryRun): array
    {
        $pattern = '"('.implode('|', self::SENSITIVE_KEYS).')":';
        $rows = $this->connection->fetchAllKeyValue('SELECT id, context FROM audit_logs WHERE context ~ ? ORDER BY id', [$pattern]);
        $purged = 0;
        $errors = [];
        foreach ($rows as $id => $context) {
            $data = json_decode((string) $context, true);
            if (!\is_array($data)) {
                $errors[] = \sprintf('audit_logs id %s : contexte JSON illisible.', $id);
                continue;
            }
            $masked = self::mask($data);
            if ($masked === $data) {
                continue;
            }
            if (!$dryRun) {
                // Encodage par défaut de json_encode(), comme le cast « array » de Laravel.
                $this->connection->update('audit_logs', ['context' => json_encode($masked, \JSON_THROW_ON_ERROR)], ['id' => $id]);
            }
            ++$purged;
        }
        $io->writeln(\sprintf('%d ligne(s) d\'audit purgée(s).', $purged));

        return $errors;
    }

    /**
     * @param array<mixed> $context
     *
     * @return array<mixed>
     */
    public static function mask(array $context): array
    {
        foreach ($context as $key => $value) {
            if (\in_array($key, ['old', 'new'], true) && \is_array($value)) {
                $context[$key] = self::mask($value);
            } elseif (\in_array($key, self::SENSITIVE_KEYS, true) && null !== $value && self::MASK !== $value) {
                $context[$key] = self::MASK;
            }
        }

        return $context;
    }
}
