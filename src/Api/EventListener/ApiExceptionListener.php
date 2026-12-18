<?php

declare(strict_types=1);

namespace App\Api\EventListener;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Api\ApiProblem;
use App\Api\ValidationErrorFormat;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/**
 * Erreurs de l'API au format JSON de Laravel. Passe après le pare-feu (priorité 1), qui
 * répond aux erreurs d'authentification et d'ability, et avant le rendu d'API Platform.
 */
#[AsEventListener(priority: -1)]
final readonly class ApiExceptionListener
{
    public function __construct(
        #[Autowire(service: 'serializer.name_converter.camel_case_to_snake_case')]
        private NameConverterInterface $nameConverter,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (1 !== preg_match('#^/api(/|$)#', $request->getPathInfo())) {
            return;
        }

        $exception = $event->getThrowable();
        $operation = $request->attributes->get('_api_operation');
        $extraProperties = $operation instanceof HttpOperation ? $operation->getExtraProperties() : [];

        $response = match (true) {
            $exception instanceof ApiProblem => new JsonResponse($exception->body, $exception->getStatusCode()),
            $exception instanceof ValidationException => $this->validationResponse($exception, $extraProperties[ValidationErrorFormat::KEY] ?? ValidationErrorFormat::SUMMARY),
            $exception instanceof NotFoundHttpException && isset($extraProperties[ApiProblem::NOT_FOUND]) => new JsonResponse($extraProperties[ApiProblem::NOT_FOUND], Response::HTTP_NOT_FOUND),
            $exception instanceof HttpExceptionInterface => new JsonResponse(['message' => self::message($exception, $request)], $exception->getStatusCode(), $exception->getHeaders()),
            default => null,
        };
        if ($response instanceof \Symfony\Component\HttpFoundation\JsonResponse) {
            $event->setResponse($response);
        }
    }

    private function validationResponse(ValidationException $exception, string $format): JsonResponse
    {
        $errors = [];
        foreach ($exception->getConstraintViolationList() as $violation) {
            $path = preg_replace('/\[([^\]]+)\]/', '.$1', $violation->getPropertyPath()) ?? '';
            $field = implode('.', array_map($this->nameConverter->normalize(...), explode('.', ltrim($path, '.'))));
            $errors[$field][] = (string) $violation->getMessage();
        }

        return new JsonResponse(ValidationErrorFormat::body($format, $errors), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * Messages de Laravel pour une route inconnue ou une méthode non prise en charge.
     */
    private static function message(HttpExceptionInterface $exception, Request $request): string
    {
        $path = ltrim($request->getPathInfo(), '/');
        if ($exception instanceof MethodNotAllowedHttpException) {
            $methods = explode(', ', $exception->getHeaders()['Allow'] ?? '');
            if (\in_array('GET', $methods, true)) {
                $methods[] = 'HEAD';
            }

            return \sprintf('The %s method is not supported for route %s. Supported methods: %s.', $request->getMethod(), $path, implode(', ', array_unique($methods)));
        }
        if ($exception instanceof NotFoundHttpException && $exception->getPrevious() instanceof ResourceNotFoundException) {
            return \sprintf('The route %s could not be found.', $path);
        }

        return '' !== $exception->getMessage() ? $exception->getMessage() : (Response::$statusTexts[$exception->getStatusCode()] ?? 'Error');
    }
}
