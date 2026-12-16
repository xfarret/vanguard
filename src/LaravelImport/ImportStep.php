<?php

declare(strict_types=1);

namespace App\LaravelImport;

use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Une étape de la reprise des données Laravel (app:import-from-laravel).
 *
 * Chaque étape est rejouable : sur des données déjà reprises, elle ne change rien.
 * L'ordre d'exécution suit la constante PRIORITY (la plus haute d'abord).
 */
#[AutoconfigureTag(self::TAG)]
interface ImportStep
{
    public const string TAG = 'app.laravel_import_step';

    public function getDescription(): string;

    /**
     * @return list<string> erreurs bloquantes (vide si l'étape a réussi)
     */
    public function run(SymfonyStyle $io, bool $dryRun): array;
}
