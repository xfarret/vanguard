<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\NotificationStream;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Données du formulaire des flux de notification (Livewire NotificationStreamForm).
 */
final class NotificationStreamData
{
    /**
     * Libellé et type du champ « value » de chaque type.
     */
    public const array VALUE_FIELDS = [
        NotificationStream::TYPE_DISCORD => ['Webhook URL', 'url'],
        NotificationStream::TYPE_SLACK => ['Webhook URL', 'url'],
        NotificationStream::TYPE_TEAMS => ['Webhook URL', 'url'],
        NotificationStream::TYPE_EMAIL => ['Email Address', 'email'],
        NotificationStream::TYPE_PUSHOVER => ['API Token', 'text'],
        NotificationStream::TYPE_TELEGRAM => ['ID', 'text'],
    ];

    private const array VALUE_PATTERNS = [
        NotificationStream::TYPE_DISCORD => '/^https:\/\/discord\.com\/api\/webhooks\//',
        NotificationStream::TYPE_SLACK => '/^https:\/\/hooks\.slack\.com\/services\//',
        NotificationStream::TYPE_TEAMS => '/^https:\/\/.*\.webhook\.office\.com\/webhookb2\/.+/i',
        NotificationStream::TYPE_TELEGRAM => '/^\d+$/',
    ];

    private const array VALUE_ERRORS = [
        NotificationStream::TYPE_DISCORD => 'Please enter a valid Discord webhook URL.',
        NotificationStream::TYPE_SLACK => 'Please enter a valid Slack webhook URL.',
        NotificationStream::TYPE_TEAMS => 'Please enter a valid Microsoft Teams Webhook URL.',
        NotificationStream::TYPE_EMAIL => 'Please enter a valid email address.',
        NotificationStream::TYPE_PUSHOVER => 'Please enter a valid Pushover API Token.',
        NotificationStream::TYPE_TELEGRAM => 'Please enter a valid Telegram ID.',
    ];

    #[Assert\NotBlank(message: 'Please enter a label.')]
    #[Assert\Length(max: 255, maxMessage: 'The label must not exceed 255 characters.')]
    public string $label = '';

    #[Assert\NotBlank(message: 'Please select a notification type.')]
    public string $type = NotificationStream::TYPE_EMAIL;

    #[Assert\NotBlank(message: 'Please enter a value for the selected notification type.')]
    public string $value = '';

    public bool $successNotification = false;

    public bool $failedNotification = true;

    public ?string $additionalFieldOne = null;

    public ?string $additionalFieldTwo = null;

    public static function fromEntity(NotificationStream $stream): self
    {
        $data = new self();
        $data->label = $stream->getLabel();
        $data->type = $stream->getType();
        $data->value = (string) $stream->getValue();
        $data->successNotification = $stream->hasSuccessfulBackupNotificationsEnabled();
        $data->failedNotification = $stream->hasFailedBackupNotificationsEnabled();
        $data->additionalFieldOne = $stream->getAdditionalFieldOne();
        $data->additionalFieldTwo = $stream->getAdditionalFieldTwo();

        return $data;
    }

    /**
     * Seul Pushover a un champ de plus : la clé de l'utilisateur.
     */
    public function hasUserKey(): bool
    {
        return NotificationStream::TYPE_PUSHOVER === $this->type;
    }

    #[Assert\Callback]
    public function validateValue(ExecutionContextInterface $context): void
    {
        if ('' === $this->value) {
            return;
        }

        $valid = match ($this->type) {
            NotificationStream::TYPE_EMAIL => false !== filter_var($this->value, \FILTER_VALIDATE_EMAIL),
            NotificationStream::TYPE_PUSHOVER => true,
            default => $this->valueMatchesType(),
        };
        if (!$valid) {
            $context->buildViolation(self::VALUE_ERRORS[$this->type] ?? 'Please enter a valid value for the selected notification type.')
                ->atPath('value')
                ->addViolation();
        }

        if ($this->hasUserKey() && null === $this->additionalFieldOne) {
            $context->buildViolation('Please enter a valid Pushover User Key.')->atPath('additionalFieldOne')->addViolation();
        }
    }

    /**
     * Les webhooks doivent aussi être des URL (règle « url » de Laravel), pas l'ID Telegram.
     */
    private function valueMatchesType(): bool
    {
        $pattern = self::VALUE_PATTERNS[$this->type] ?? null;
        if (null === $pattern || 1 !== preg_match($pattern, $this->value)) {
            return false;
        }

        return NotificationStream::TYPE_TELEGRAM === $this->type || false !== filter_var($this->value, \FILTER_VALIDATE_URL);
    }

    public function applyTo(NotificationStream $stream, ClockInterface $clock): NotificationStream
    {
        $now = $clock->now();

        return $stream->setLabel($this->label)
            ->setType($this->type)
            ->setValue($this->value)
            ->setReceiveSuccessfulBackupNotifications($this->successNotification ? $now : null)
            ->setReceiveFailedBackupNotifications($this->failedNotification ? $now : null)
            ->setAdditionalFieldOne($this->hasUserKey() ? $this->additionalFieldOne : null)
            ->setAdditionalFieldTwo($this->hasUserKey() ? $this->additionalFieldTwo : null);
    }
}
