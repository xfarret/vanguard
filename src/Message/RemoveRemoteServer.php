<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Retire la clé SSH de Vanguard d'un serveur marqué pour suppression, prévient son
 * propriétaire, puis supprime le serveur. Remplace RemoveSSHKeyJob et RemoveServerJob.
 */
final readonly class RemoveRemoteServer
{
    public function __construct(
        public int $remoteServerId,
    ) {
    }
}
