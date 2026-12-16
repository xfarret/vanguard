<?php

declare(strict_types=1);

namespace App\Doctrine\Type;

use App\Security\Encryption\LaravelEncrypter;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Colonne chiffrée au format Laravel (cast « encrypted »). La valeur est déchiffrée au
 * chargement et chiffrée à l'écriture : les entités ne manipulent que du texte clair.
 *
 * La colonne garde le type SQL du schéma Laravel : VARCHAR si une longueur est mappée,
 * TEXT sinon. Le chiffreur est fourni au démarrage du noyau (Kernel::boot()), car DBAL
 * instancie les types lui-même.
 */
final class EncryptedStringType extends Type
{
    public const string NAME = 'laravel_encrypted';

    /**
     * Statique : DoctrineBundle crée (ou remplace) l'instance du type à l'ouverture de la
     * connexion, après le démarrage du noyau.
     *
     * @var (\Closure(): LaravelEncrypter)|null
     */
    private static ?\Closure $encrypterFactory = null;

    private static ?LaravelEncrypter $encrypter = null;

    /**
     * @param \Closure(): LaravelEncrypter $factory appelée au premier usage, pour que le
     *                                       noyau démarre même sans LARAVEL_APP_KEY
     */
    public static function setEncrypterFactory(\Closure $factory): void
    {
        self::$encrypterFactory = $factory;
        self::$encrypter = null;
    }

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return isset($column['length'])
            ? $platform->getStringTypeDeclarationSQL($column)
            : $platform->getClobTypeDeclarationSQL($column);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        return $this->encrypter()->encryptString((string) $value);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }

        return $this->encrypter()->decryptString((string) $value);
    }

    private function encrypter(): LaravelEncrypter
    {
        if (!self::$encrypter instanceof \App\Security\Encryption\LaravelEncrypter) {
            $factory = self::$encrypterFactory ?? throw new \LogicException('Le chiffreur n\'est pas configuré : le noyau Symfony n\'a pas démarré.');
            self::$encrypter = $factory();
        }

        return self::$encrypter;
    }
}
