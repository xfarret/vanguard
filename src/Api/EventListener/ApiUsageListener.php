<?php

declare(strict_types=1);

namespace App\Api\EventListener;

use App\Entity\User;
use App\Manager\ApiUsageManager;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Enregistre chaque appel de l'API dans api_usages (middleware TrackAPIUsage) : routes
 * connues et utilisateur authentifié seulement. Une erreur d'écriture est journalisée sans
 * changer la réponse.
 */
#[AsEventListener]
final readonly class ApiUsageListener
{
    public function __construct(
        private Security $security,
        private ApiUsageManager $apiUsageManager,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $user = $this->security->getUser();
        if (!$event->isMainRequest()
            || !$user instanceof User
            || !$request->attributes->has('_route')
            || 1 !== preg_match('#^/api/(?!sanctum/token$|docs)#', $request->getPathInfo())) {
            return;
        }

        $start = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));
        try {
            $this->apiUsageManager->record($user, ltrim($request->getPathInfo(), '/'), $request->getMethod(), $event->getResponse()->getStatusCode(), (int) ((microtime(true) - $start) * 1000));
        } catch (\Throwable $e) {
            $this->logger->error('Failed to log API usage: '.$e->getMessage(), ['exception' => $e, 'request' => $request->getPathInfo()]);
        }
    }
}
