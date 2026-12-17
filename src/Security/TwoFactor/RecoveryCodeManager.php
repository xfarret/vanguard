<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\Backup\BackupCodeManagerInterface;

/**
 * Codes de secours de laragear, saisis dans le même champ que le code de l'application.
 */
final readonly class RecoveryCodeManager implements BackupCodeManagerInterface
{
    public function __construct(
        private TwoFactorAuthentications $twoFactorAuthentications,
    ) {
    }

    /**
     * Le code est consommé ici, sous verrou, pour qu'une autre requête ne puisse pas
     * l'utiliser entre la vérification et invalidateBackupCode().
     */
    public function isBackupCode(object $user, #[\SensitiveParameter] string $code): bool
    {
        return $user instanceof User && $this->twoFactorAuthentications->useRecoveryCode($user, $code);
    }

    public function invalidateBackupCode(object $user, #[\SensitiveParameter] string $code): void
    {
    }
}
