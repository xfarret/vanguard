<?php

declare(strict_types=1);

namespace App\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;

/**
 * Type PostgreSQL « inet » (adresse IP), utilisé par les colonnes users.registration_ip
 * et users.most_recent_login_ip du schéma Laravel. La valeur reste une chaîne en PHP.
 */
final class InetType extends StringType
{
    public const string NAME = 'inet';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return 'INET';
    }
}
