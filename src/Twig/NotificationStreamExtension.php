<?php

declare(strict_types=1);

namespace App\Twig;

use App\Helper\NotificationStreamHelper;
use Twig\Attribute\AsTwigFunction;

final class NotificationStreamExtension
{
    #[AsTwigFunction('notification_stream_label')]
    public function label(string $type): ?string
    {
        return NotificationStreamHelper::label($type);
    }

    #[AsTwigFunction('notification_stream_icon')]
    public function icon(string $type): string
    {
        return NotificationStreamHelper::icon($type);
    }
}
