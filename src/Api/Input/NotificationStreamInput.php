<?php

declare(strict_types=1);

namespace App\Api\Input;

use App\Entity\NotificationStream;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Champs de NotificationStreamController::validateNotificationStream().
 */
final class NotificationStreamInput
{
    /**
     * Valeurs acceptées par la règle « boolean » de Laravel.
     */
    private const array BOOLEANS = [true, false, 0, 1, '0', '1'];

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    #[Assert\NotBlank]
    #[Assert\Choice(choices: [
        NotificationStream::TYPE_EMAIL,
        NotificationStream::TYPE_DISCORD,
        NotificationStream::TYPE_SLACK,
        NotificationStream::TYPE_TEAMS,
        NotificationStream::TYPE_PUSHOVER,
        NotificationStream::TYPE_TELEGRAM,
    ])]
    public ?string $type = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $value = null;

    /**
     * @var array{on_success?: mixed, on_failure?: mixed}|null
     */
    #[Assert\NotNull]
    #[Assert\Collection(
        fields: [
            'on_success' => [new Assert\NotNull(), new Assert\Choice(choices: self::BOOLEANS)],
            'on_failure' => [new Assert\NotNull(), new Assert\Choice(choices: self::BOOLEANS)],
        ],
        allowExtraFields: true,
    )]
    public ?array $notifications = null;

    public function applyTo(NotificationStream $stream): NotificationStream
    {
        return $stream->setLabel((string) $this->label)
            ->setType((string) $this->type)
            ->setValue($this->value)
            ->setNotificationPreferences((bool) ($this->notifications['on_success'] ?? false), (bool) ($this->notifications['on_failure'] ?? false));
    }
}
