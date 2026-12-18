<?php

declare(strict_types=1);

namespace App\Api\Resource;

/**
 * Dates telles que l'API Laravel les sérialisait.
 */
final class ApiDate
{
    /**
     * Colonne avec un cast « datetime » (created_at, updated_at...) : Carbon en JSON.
     */
    public static function iso(?\DateTimeInterface $date): ?string
    {
        return $date instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z') : null;
    }

    /**
     * Colonne sans cast : la valeur de PostgreSQL, sans fuseau.
     */
    public static function raw(?\DateTimeInterface $date): ?string
    {
        return $date?->format('Y-m-d H:i:s');
    }
}
