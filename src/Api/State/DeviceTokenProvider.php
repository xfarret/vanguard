<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class DeviceTokenProvider implements ProviderInterface
{
    public function __construct(
        #[Autowire('%env(bool:ENABLE_DEVICE_AUTH_ENDPOINT)%')]
        private bool $enabled,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): null
    {
        if (!$this->enabled) {
            throw ApiProblem::message(Response::HTTP_NOT_FOUND, 'Device authentication endpoint is not available.');
        }

        return null;
    }
}
