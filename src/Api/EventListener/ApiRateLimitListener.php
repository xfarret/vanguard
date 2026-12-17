<?php

declare(strict_types=1);

namespace App\Api\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limites de débit de l'API par utilisateur, après le pare-feu (priorité 8) : 60 requêtes
 * par minute, dont 30 écritures et 20 lectures du statut d'une tâche. Les en-têtes
 * X-RateLimit-* sont ceux du middleware throttle de Laravel.
 */
final readonly class ApiRateLimitListener
{
    private const string LIMIT_ATTRIBUTE = '_api_rate_limit';

    public function __construct(
        private Security $security,
        #[Autowire(service: 'limiter.api')]
        private RateLimiterFactoryInterface $limiter,
        #[Autowire(service: 'limiter.api_write')]
        private RateLimiterFactoryInterface $writeLimiter,
        #[Autowire(service: 'limiter.api_backup_status')]
        private RateLimiterFactoryInterface $statusLimiter,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 6)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $user = $this->security->getUser();
        if (!$event->isMainRequest() || !$user instanceof User || 1 !== preg_match('#^/api/(?!sanctum/token$|docs)#', $request->getPathInfo())) {
            return;
        }

        $key = (string) $user->getId();
        $limiters = [$this->limiter];
        if (self::isWrite($request)) {
            $limiters[] = $this->writeLimiter;
        }
        if (1 === preg_match('#^/api/backup-tasks/[^/]+/status$#', $request->getPathInfo())) {
            $limiters[] = $this->statusLimiter;
        }

        foreach ($limiters as $limiter) {
            $limit = $limiter->create($key)->consume();
            $request->attributes->set(self::LIMIT_ATTRIBUTE, $request->attributes->get(self::LIMIT_ATTRIBUTE, $limit));
            if (!$limit->isAccepted()) {
                $retryAfter = max(0, $limit->getRetryAfter()->getTimestamp() - time());
                $event->setResponse(new JsonResponse(['message' => 'Too Many Attempts.'], Response::HTTP_TOO_MANY_REQUESTS, [
                    'Retry-After' => (string) $retryAfter,
                    'X-RateLimit-Reset' => (string) $limit->getRetryAfter()->getTimestamp(),
                    'X-RateLimit-Limit' => (string) $limit->getLimit(),
                    'X-RateLimit-Remaining' => '0',
                ]));

                return;
            }
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        $limit = $event->getRequest()->attributes->get(self::LIMIT_ATTRIBUTE);
        if (!$limit instanceof RateLimit || $event->getResponse()->headers->has('X-RateLimit-Limit')) {
            return;
        }
        $event->getResponse()->headers->add([
            'X-RateLimit-Limit' => (string) $limit->getLimit(),
            'X-RateLimit-Remaining' => (string) $limit->getRemainingTokens(),
        ]);
    }

    /**
     * Routes du groupe « throttle:30 » de routes/api.php : les écritures sauf le lancement
     * d'une tâche, et la clé SSH.
     */
    private static function isWrite(Request $request): bool
    {
        $path = $request->getPathInfo();

        return '/api/ssh-key' === $path || (!$request->isMethodSafe() && 1 !== preg_match('#/run$#', $path));
    }
}
