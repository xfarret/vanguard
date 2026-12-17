<?php

declare(strict_types=1);

namespace App\Api\Resource;

/**
 * Liste non paginée, sérialisée en {"data": [...]}.
 *
 * @template T of object
 */
final readonly class ResourceList
{
    /**
     * @param list<T> $items
     */
    public function __construct(public array $items)
    {
    }
}
