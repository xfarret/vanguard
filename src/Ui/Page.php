<?php

declare(strict_types=1);

namespace App\Ui;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Une page d'une liste (paginate() de Laravel), avec le nom du paramètre de la requête
 * qui porte le numéro de page.
 *
 * @template T
 */
final readonly class Page
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $number,
        public int $perPage,
        public int $total,
        public string $pageName = 'page',
    ) {
    }

    /**
     * @return self<mixed>
     */
    public static function fromQuery(QueryBuilder $query, int $number, int $perPage, string $pageName = 'page'): self
    {
        $perPage = max(1, $perPage);
        $number = max(1, $number);
        $paginator = new Paginator($query->setFirstResult(($number - 1) * $perPage)->setMaxResults($perPage));

        return new self(array_values(iterator_to_array($paginator)), $number, $perPage, \count($paginator), $pageName);
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPages(): bool
    {
        return $this->lastPage() > 1;
    }

    public function firstItem(): int
    {
        return [] === $this->items ? 0 : ($this->number - 1) * $this->perPage + 1;
    }

    public function lastItem(): int
    {
        return [] === $this->items ? 0 : $this->firstItem() + \count($this->items) - 1;
    }

    /**
     * Numéros de page à afficher, null pour les points de suspension.
     *
     * @return list<int|null>
     */
    public function links(): array
    {
        $last = $this->lastPage();
        if ($last <= 9) {
            return range(1, $last);
        }

        $links = [];
        foreach (range(1, $last) as $page) {
            if (1 === $page || $last === $page || abs($page - $this->number) <= 2) {
                $links[] = $page;
            } elseif (null !== end($links)) {
                $links[] = null;
            }
        }

        return $links;
    }
}
