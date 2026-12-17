<?php

declare(strict_types=1);

namespace App\Helper;

final class TimezoneHelper
{
    /**
     * Fuseaux proposés aux utilisateurs, avec leur décalage du moment (formatTimezones() de
     * Laravel) : « (GMT +01:00) Paris (Europe) ».
     *
     * @return array<string, string> identifiant => libellé
     */
    public static function choices(\DateTimeImmutable $now): array
    {
        $choices = [];
        foreach (\DateTimeZone::listIdentifiers() as $identifier) {
            $parts = explode('/', $identifier, 2);
            $city = str_replace('_', ' ', $parts[1] ?? '');
            $offset = $now->setTimezone(new \DateTimeZone($identifier))->format('P');
            $choices[$identifier] = \sprintf('(GMT %s) %s (%s)', $offset, $city, $parts[0]);
        }

        return $choices;
    }
}
