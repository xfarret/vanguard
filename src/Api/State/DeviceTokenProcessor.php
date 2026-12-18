<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Api\ApiProblem;
use App\Api\Input\DeviceLoginInput;
use App\Service\ApiTokenService;
use App\Service\UserService;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Crée un jeton avec toutes les abilities (User::createMobileToken()) et prévient
 * l'utilisateur par mail. Écart voulu : 5 essais par minute pour une adresse et une IP,
 * comme le formulaire de connexion.
 *
 * @implements ProcessorInterface<DeviceLoginInput, JsonResponse>
 */
final readonly class DeviceTokenProcessor implements ProcessorInterface
{
    public function __construct(
        private UserService $userService,
        private ApiTokenService $apiTokenService,
        #[Autowire(service: 'limiter.api_device_login')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $request = $context['request'] ?? null;
        \assert($request instanceof Request);
        $limit = $this->limiter->create(mb_strtolower((string) $data->email).'-'.$request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            throw ApiProblem::message(Response::HTTP_TOO_MANY_REQUESTS, 'Too Many Attempts.');
        }

        $user = $this->userService->findByCredentials((string) $data->email, (string) $data->password);
        if (!$user instanceof \App\Entity\User) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation('The provided credentials are incorrect.', null, [], $data, 'email', $data->email)]));
        }

        return new JsonResponse(['token' => $this->apiTokenService->createMobileToken($user, (string) $data->deviceName)]);
    }
}
