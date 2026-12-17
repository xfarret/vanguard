<?php

declare(strict_types=1);

namespace App\Twig\Components;

use Symfony\UX\LiveComponent\ComponentToolsTrait;

/**
 * Notifications d'un composant Live (Toaster::success() de Laravel), affichées par le
 * contrôleur Stimulus « toaster » sans recharger la page.
 */
trait Toasts
{
    use ComponentToolsTrait;

    private function toast(string $type, string $message): void
    {
        $this->dispatchBrowserEvent('toast', ['type' => $type, 'message' => $message]);
    }
}
