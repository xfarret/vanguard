<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Api\ApiProblem;
use App\Api\Input\RemoteServerInput;
use App\Api\State\RemoteServerProcessor;
use App\Api\State\RemoteServerProvider;
use App\Api\ValidationErrorFormat;
use App\Entity\RemoteServer;

#[ApiResource(
    shortName: 'RemoteServer',
    operations: [
        new GetCollection(uriTemplate: '/remote-servers'),
        new Get(uriTemplate: '/remote-servers/{id}'),
        new Post(uriTemplate: '/remote-servers', input: RemoteServerInput::class),
        new Put(uriTemplate: '/remote-servers/{id}', input: RemoteServerInput::class),
        new Delete(uriTemplate: '/remote-servers/{id}'),
    ],
    provider: RemoteServerProvider::class,
    processor: RemoteServerProcessor::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Remote server not found'],
        ValidationErrorFormat::KEY => ValidationErrorFormat::GIVEN_DATA_WITH_ERROR,
    ],
)]
final readonly class RemoteServerResource
{
    /**
     * @param array{ip_address: string, username: string, port: int, database_username: ?string, is_database_password_set: bool} $connection
     * @param array{connectivity: ?string, last_connected_at: ?string}                                                          $status
     */
    public function __construct(
        public int $id,
        public int $userId,
        public string $label,
        public array $connection,
        public array $status,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {
    }

    public static function fromEntity(RemoteServer $server): self
    {
        return new self(
            (int) $server->getId(),
            (int) $server->getUser()->getId(),
            $server->getLabel(),
            [
                'ip_address' => $server->getIpAddress(),
                'username' => $server->getUsername(),
                // Écart : Laravel renvoyait la chaîne de la colonne à la lecture.
                'port' => (int) $server->getPort(),
                'database_username' => $server->getDatabaseUsername(),
                'is_database_password_set' => null !== $server->getDatabasePassword(),
            ],
            [
                'connectivity' => $server->getConnectivityStatus(),
                'last_connected_at' => ApiDate::raw($server->getLastConnectedAt()),
            ],
            ApiDate::iso($server->getCreatedAt()),
            ApiDate::iso($server->getUpdatedAt()),
        );
    }
}
