<?php

declare(strict_types=1);

namespace App\Message;

final readonly class CheckBackupDestinationConnection
{
    public function __construct(
        public int $backupDestinationId,
    ) {
    }
}
