<?php

declare(strict_types=1);

namespace App\Api\Pagination;

use App\Ui\Page;
use Symfony\Component\HttpFoundation\Request;

/**
 * Page d'une collection, sérialisée comme la réponse de paginate() dans Laravel :
 * {"data": [...], "links": {...}, "meta": {...}}. Les paramètres page et per_page sont
 * lus comme Laravel : une page invalide donne la première, per_page n'a pas de maximum.
 *
 * @template T of object
 */
final readonly class Paginator
{
    public const int DEFAULT_PER_PAGE = 15;

    /**
     * Pages affichées de chaque côté de la page courante (onEachSide de Laravel).
     */
    private const int ON_EACH_SIDE = 3;

    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $currentPage,
        public int $perPage,
        public string $path,
    ) {
    }

    /**
     * @template E of object
     *
     * @param \Closure(int, int): Page<mixed> $fetch lit la page (numéro, taille)
     * @param class-string<E>                $class
     * @param \Closure(E): T                  $map
     *
     * @return self<T>
     */
    public static function fromRequest(Request $request, \Closure $fetch, string $class, \Closure $map): self
    {
        $page = filter_var($request->query->get('page'), \FILTER_VALIDATE_INT);
        $page = false !== $page && $page >= 1 ? $page : 1;
        $perPage = (int) $request->query->get('per_page', (string) self::DEFAULT_PER_PAGE);
        $perPage = $perPage >= 1 ? $perPage : self::DEFAULT_PER_PAGE;

        $results = $fetch($page, $perPage);
        $entities = array_values(array_filter($results->items, static fn (mixed $item): bool => $item instanceof $class));

        return new self(array_map($map, $entities), $results->total, $page, $perPage, $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo());
    }

    /**
     * @param list<mixed> $data les éléments déjà normalisés
     *
     * @return array<string, mixed>
     */
    public function toArray(array $data): array
    {
        $lastPage = max((int) ceil($this->total / $this->perPage), 1);
        $hasItems = [] !== $this->items;
        $previous = $this->currentPage > 1 ? $this->url($this->currentPage - 1) : null;
        $next = $this->currentPage < $lastPage ? $this->url($this->currentPage + 1) : null;

        $links = [['url' => $previous, 'label' => '&laquo; Previous', 'page' => $this->currentPage > 1 ? $this->currentPage - 1 : null, 'active' => false]];
        foreach ($this->window($lastPage) as $range) {
            if (null === $range) {
                $links[] = ['url' => null, 'label' => '...', 'active' => false];
                continue;
            }
            foreach ($range as $page) {
                $links[] = ['url' => $this->url($page), 'label' => (string) $page, 'page' => $page, 'active' => $page === $this->currentPage];
            }
        }
        $links[] = ['url' => $next, 'label' => 'Next &raquo;', 'page' => null !== $next ? $this->currentPage + 1 : null, 'active' => false];

        return [
            'data' => $data,
            'links' => [
                'first' => $this->url(1),
                'last' => $this->url($lastPage),
                'prev' => $previous,
                'next' => $next,
            ],
            'meta' => [
                'current_page' => $this->currentPage,
                'from' => $hasItems ? ($this->currentPage - 1) * $this->perPage + 1 : null,
                'last_page' => $lastPage,
                'links' => $links,
                'path' => $this->path,
                'per_page' => $this->perPage,
                'to' => $hasItems ? ($this->currentPage - 1) * $this->perPage + \count($this->items) : null,
                'total' => $this->total,
            ],
        ];
    }

    private function url(int $page): string
    {
        return $this->path.'?page='.$page;
    }

    /**
     * Groupes de pages des liens, séparés par null (« ... ») : UrlWindow de Laravel.
     *
     * @return list<list<int>|null>
     */
    private function window(int $lastPage): array
    {
        $window = self::ON_EACH_SIDE + 4;
        if ($lastPage < self::ON_EACH_SIDE * 2 + 8) {
            return [range(1, $lastPage)];
        }
        $start = range(1, 2);
        $finish = range($lastPage - 1, $lastPage);
        if ($this->currentPage <= $window) {
            return [range(1, $window + self::ON_EACH_SIDE), null, $finish];
        }
        if ($this->currentPage > $lastPage - $window) {
            return [$start, null, range($lastPage - ($window + self::ON_EACH_SIDE - 1), $lastPage)];
        }

        return [$start, null, range($this->currentPage - self::ON_EACH_SIDE, $this->currentPage + self::ON_EACH_SIDE), null, $finish];
    }
}
