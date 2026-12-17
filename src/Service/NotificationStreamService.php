<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\NotificationStream;
use App\Entity\User;
use App\Form\NotificationStreamData;
use App\Manager\NotificationStreamManager;
use Symfony\Component\Clock\ClockInterface;

readonly class NotificationStreamService
{
    public function __construct(
        private NotificationStreamManager $notificationStreamManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Crée le flux quand $stream est null, sinon le modifie.
     */
    public function save(NotificationStreamData $data, ?NotificationStream $stream, User $user): NotificationStream
    {
        $stream = $data->applyTo($stream ?? new NotificationStream()->setUser($user), $this->clock);
        $this->notificationStreamManager->save($stream);

        return $stream;
    }
}
