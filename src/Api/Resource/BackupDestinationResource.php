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
use App\Api\Input\BackupDestinationInput;
use App\Api\State\BackupDestinationProcessor;
use App\Api\State\BackupDestinationProvider;
use App\Entity\BackupDestination;

/**
 * Les champs propres à un type ne sont présents que pour ce type, et les secrets S3
 * jamais : les propriétés non initialisées ne sont pas sérialisées.
 */
#[ApiResource(
    shortName: 'BackupDestination',
    operations: [
        new GetCollection(uriTemplate: '/backup-destinations'),
        new Get(uriTemplate: '/backup-destinations/{id}'),
        new Post(uriTemplate: '/backup-destinations', input: BackupDestinationInput::class),
        new Put(uriTemplate: '/backup-destinations/{id}', input: BackupDestinationInput::class),
        new Delete(uriTemplate: '/backup-destinations/{id}'),
    ],
    provider: BackupDestinationProvider::class,
    processor: BackupDestinationProcessor::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Backup destination not found'],
    ],
)]
final class BackupDestinationResource
{
    public int $id;
    public int $userId;
    public string $label;
    public string $type;
    public ?string $typeHuman;
    public ?string $createdAt;
    public ?string $updatedAt;
    public ?string $sftpHost;
    public int $sftpPort;
    public ?string $sftpUsername;
    public ?string $sftpPath;
    public ?string $s3BucketName;
    public bool $pathStyleEndpoint;
    public ?string $s3Region;
    public ?string $s3Endpoint;

    public static function fromEntity(BackupDestination $destination): self
    {
        $resource = new self();
        $resource->id = (int) $destination->getId();
        $resource->userId = (int) $destination->getUser()->getId();
        $resource->label = $destination->getLabel();
        $resource->type = $destination->getType();
        $resource->typeHuman = $destination->getTypeLabel();
        $resource->createdAt = ApiDate::iso($destination->getCreatedAt());
        $resource->updatedAt = ApiDate::iso($destination->getUpdatedAt());

        if (BackupDestination::TYPE_SFTP === $destination->getType()) {
            $resource->sftpHost = $destination->getSftpHost();
            $resource->sftpPort = $destination->getSftpPort() ?: 22;
            $resource->sftpUsername = $destination->getSftpUsername();
            $resource->sftpPath = $destination->getSftpPath();
        } elseif (BackupDestination::TYPE_LOCAL !== $destination->getType()) {
            $resource->s3BucketName = $destination->getS3BucketName();
            $resource->pathStyleEndpoint = $destination->isPathStyleEndpoint();
            if (BackupDestination::TYPE_S3 === $destination->getType()) {
                $resource->s3Region = $destination->getCustomS3Region();
            } elseif (BackupDestination::TYPE_CUSTOM_S3 === $destination->getType()) {
                $resource->s3Endpoint = $destination->getCustomS3Endpoint();
            }
        }

        return $resource;
    }
}
