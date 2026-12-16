<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use App\BackupEngine\Model\DestinationSettings;
use App\BackupEngine\Ssh\SftpClient;

interface DestinationFactory
{
    /**
     * @param SftpClient $server connexion au serveur sauvegardé (utilisée par la destination locale)
     */
    public function create(DestinationSettings $settings, SftpClient $server, ?string $storePath): Destination;
}
