<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Api\State\SshKeyProvider;

/**
 * GET /api/ssh-key : la clé publique de Vanguard, à ajouter dans authorized_keys. La
 * réponse n'a pas d'enveloppe « data » : {"public_key": "..."}.
 */
#[ApiResource(
    shortName: 'SshKey',
    operations: [new Get(uriTemplate: '/ssh-key', uriVariables: [])],
    provider: SshKeyProvider::class,
)]
final readonly class SshKeyResource
{
    public function __construct(
        public string $publicKey,
    ) {
    }
}
