<?php

declare(strict_types=1);

namespace App\BackupEngine\Destination;

use Psr\Log\LoggerInterface;

/**
 * Fonctions communes aux destinations (trait BackupHelpers dans Laravel).
 */
trait TransferHelpers
{
    private readonly LoggerInterface $logger;

    private readonly int $retryDelaySeconds;

    /**
     * Relance l'opération tant qu'elle renvoie false, $attempts fois au plus.
     *
     * @param callable(): bool $operation
     */
    private function retry(callable $operation, int $attempts): bool
    {
        for ($attempt = 1; $attempt <= $attempts; ++$attempt) {
            if ($operation()) {
                return true;
            }
            $this->logger->warning('Command failed, retrying...', ['attempt' => $attempt, 'max_retries' => $attempts]);
            if ($attempt < $attempts && $this->retryDelaySeconds > 0) {
                sleep($this->retryDelaySeconds);
            }
        }

        return false;
    }

    /**
     * Motif sans joker : le chemin doit le contenir. Sinon, fnmatch() sur le nom du fichier.
     */
    private static function matchesPattern(string $path, string $pattern): bool
    {
        if (false === strpbrk($pattern, '*?[')) {
            return str_contains($path, $pattern);
        }

        return fnmatch($pattern, basename($path));
    }
}
