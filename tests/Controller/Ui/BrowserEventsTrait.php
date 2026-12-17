<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use Symfony\UX\TwigComponent\Test\RenderedComponent;

trait BrowserEventsTrait
{
    /**
     * Données du premier événement « toast » envoyé au navigateur. Le PHPDoc de
     * TestLiveComponent::getDispatchedBrowserEvent() (ux-live-component 3.9.1) annonce une
     * clé « data », alors que LiveResponder écrit « payload ».
     *
     * @return array<mixed>|null
     */
    private static function dispatchedToast(RenderedComponent $render): ?array
    {
        $events = json_decode((string) $render->crawler()->filter('[data-live-name-value]')->attr('data-live-events-to-dispatch-value'), true);
        foreach (\is_array($events) ? $events : [] as $event) {
            if (\is_array($event) && 'toast' === ($event['event'] ?? null) && \is_array($event['payload'] ?? null)) {
                return $event['payload'];
            }
        }

        return null;
    }

    /**
     * Noms des modales ouvertes ou fermées par le rendu : [événement, nom].
     *
     * @return list<array{string, string}>
     */
    private static function dispatchedModalEvents(RenderedComponent $render): array
    {
        $events = json_decode((string) $render->crawler()->filter('[data-live-name-value]')->attr('data-live-events-to-dispatch-value'), true);
        $modals = [];
        foreach (\is_array($events) ? $events : [] as $event) {
            if (\is_array($event) && \in_array($event['event'] ?? null, ['open-modal', 'close-modal'], true) && \is_array($event['payload'] ?? null) && \is_string($event['payload']['name'] ?? null)) {
                $modals[] = [$event['event'], $event['payload']['name']];
            }
        }

        return $modals;
    }
}
