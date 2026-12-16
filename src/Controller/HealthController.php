<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sonde de santé pour la supervision, au même chemin que celle de Laravel.
 */
final class HealthController
{
    #[Route('/up', name: 'health', methods: ['GET'])]
    public function __invoke(): Response
    {
        return new Response('OK');
    }
}
