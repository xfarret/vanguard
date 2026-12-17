<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\Api\Input\DeviceLoginInput;
use App\Api\State\DeviceTokenProcessor;
use App\Api\State\DeviceTokenProvider;

/**
 * POST /api/sanctum/token : jeton de l'application mobile (AuthenticateDeviceController).
 * Le provider refuse la requête avant la validation quand ENABLE_DEVICE_AUTH_ENDPOINT est
 * désactivé. La réponse n'a pas d'enveloppe « data » : {"token": "..."}.
 */
#[ApiResource(
    shortName: 'DeviceToken',
    operations: [new Post(uriTemplate: '/sanctum/token', status: 200, input: DeviceLoginInput::class, read: true)],
    provider: DeviceTokenProvider::class,
    processor: DeviceTokenProcessor::class,
)]
final readonly class DeviceTokenResource
{
    public function __construct(
        public string $token,
    ) {
    }
}
