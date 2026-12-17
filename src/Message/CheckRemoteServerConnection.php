<?php

declare(strict_types=1);

namespace App\Message;

final readonly class CheckRemoteServerConnection
{
    public function __construct(
        public int $remoteServerId,
    ) {
    }
}
