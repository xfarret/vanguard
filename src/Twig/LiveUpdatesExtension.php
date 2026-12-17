<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\MercureService;
use Twig\Attribute\AsTwigFunction;

final readonly class LiveUpdatesExtension
{
    public function __construct(
        private MercureService $mercureService,
    ) {
    }

    /**
     * @param string|list<string> $topics
     */
    #[AsTwigFunction('mercure_authorize')]
    public function authorize(string|array $topics): void
    {
        $this->mercureService->authorize((array) $topics);
    }
}
