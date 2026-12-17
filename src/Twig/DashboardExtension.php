<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\GreetingService;
use Twig\Attribute\AsTwigFunction;

final readonly class DashboardExtension
{
    public function __construct(
        private GreetingService $greetingService,
    ) {
    }

    #[AsTwigFunction('greeting')]
    public function greeting(string $timezone = 'UTC'): string
    {
        return $this->greetingService->greeting($timezone);
    }
}
