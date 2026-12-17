<?php

declare(strict_types=1);

namespace App\Twig;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mercure\Authorization;
use Twig\Attribute\AsTwigFunction;

/**
 * Autorise la page à s'abonner aux sujets Mercure privés qu'elle affiche (canaux privés
 * Echo de Laravel). Authorization fusionne les sujets d'une même requête dans un cookie.
 */
final readonly class LiveUpdatesExtension
{
    public function __construct(
        private Authorization $authorization,
        private RequestStack $requestStack,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Un hub sur un autre domaine que l'application ne peut pas recevoir le cookie : la page
     * s'affiche sans mises à jour en direct.
     *
     * @param string|list<string> $topics
     */
    #[AsTwigFunction('mercure_authorize')]
    public function authorize(string|array $topics): void
    {
        $request = $this->requestStack->getMainRequest();
        if (!$request instanceof \Symfony\Component\HttpFoundation\Request) {
            return;
        }

        try {
            $this->authorization->setCookie($request, (array) $topics);
        } catch (\RuntimeException $exception) {
            $this->logger->warning('Unable to authorize the Mercure subscription to {topic}: {error}', ['topic' => implode(', ', (array) $topics), 'error' => $exception->getMessage()]);
        }
    }
}
