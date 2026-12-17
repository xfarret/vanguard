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
use App\Api\Input\NotificationStreamInput;
use App\Api\State\NotificationStreamProcessor;
use App\Api\State\NotificationStreamProvider;
use App\Api\ValidationErrorFormat;
use App\Entity\NotificationStream;

/**
 * PUT demande tous les champs, comme NotificationStreamController::update() (pas de
 * règle « sometimes »).
 */
#[ApiResource(
    shortName: 'NotificationStream',
    operations: [
        new GetCollection(uriTemplate: '/notification-streams'),
        new Get(uriTemplate: '/notification-streams/{id}'),
        new Post(uriTemplate: '/notification-streams', input: NotificationStreamInput::class),
        new Put(uriTemplate: '/notification-streams/{id}', input: NotificationStreamInput::class, extraProperties: ['standard_put' => true]),
        new Delete(uriTemplate: '/notification-streams/{id}'),
    ],
    provider: NotificationStreamProvider::class,
    processor: NotificationStreamProcessor::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Notification stream not found'],
        ValidationErrorFormat::KEY => ValidationErrorFormat::GIVEN_DATA_WITH_ERROR,
    ],
)]
final readonly class NotificationStreamResource
{
    /**
     * @param array{on_success: bool, on_failure: bool} $notifications
     */
    public function __construct(
        public int $id,
        public int $userId,
        public string $label,
        public string $type,
        public ?string $typeHuman,
        public array $notifications,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {
    }

    public static function fromEntity(NotificationStream $stream): self
    {
        return new self(
            (int) $stream->getId(),
            (int) $stream->getUser()->getId(),
            $stream->getLabel(),
            $stream->getType(),
            self::typeLabel($stream->getType()),
            [
                'on_success' => $stream->hasSuccessfulBackupNotificationsEnabled(),
                'on_failure' => $stream->hasFailedBackupNotificationsEnabled(),
            ],
            ApiDate::iso($stream->getCreatedAt()),
            ApiDate::iso($stream->getUpdatedAt()),
        );
    }

    /**
     * NotificationStream::formattedType() de Laravel, en anglais comme les réponses de l'API.
     */
    private static function typeLabel(string $type): ?string
    {
        return match ($type) {
            NotificationStream::TYPE_EMAIL => 'Email',
            NotificationStream::TYPE_DISCORD => 'Discord Webhook',
            NotificationStream::TYPE_SLACK => 'Slack Webhook',
            NotificationStream::TYPE_TEAMS => 'Teams Webhook',
            NotificationStream::TYPE_PUSHOVER => 'Pushover',
            NotificationStream::TYPE_TELEGRAM => 'Telegram',
            default => null,
        };
    }
}
