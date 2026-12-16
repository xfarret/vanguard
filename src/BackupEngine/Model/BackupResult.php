<?php

declare(strict_types=1);

namespace App\BackupEngine\Model;

final readonly class BackupResult
{
    /**
     * @param int|null $size taille du fichier envoyé, en octets
     */
    public function __construct(
        public bool $successful,
        public string $output,
        public float $duration,
        public ?int $size = null,
        public ?string $fileName = null,
        public ?\Throwable $error = null,
    ) {
    }
}
