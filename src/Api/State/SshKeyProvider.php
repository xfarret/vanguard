<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * ViewPublicSSHKeyController.
 *
 * @implements ProviderInterface<JsonResponse>
 */
final readonly class SshKeyProvider implements ProviderInterface
{
    public function __construct(
        #[Autowire('%env(resolve:SSH_PRIVATE_KEY_PATH)%')]
        private string $privateKeyPath,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $publicKeyPath = $this->privateKeyPath.'.pub';
        if (!is_file($this->privateKeyPath) || !is_file($publicKeyPath)) {
            throw ApiProblem::message(Response::HTTP_NOT_FOUND, 'Please generate SSH keys first.');
        }

        return new JsonResponse(['public_key' => file_get_contents($publicKeyPath)]);
    }
}
