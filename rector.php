<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/config',
        __DIR__.'/public',
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withSkip([
        __DIR__.'/config/reference.php',
        __DIR__.'/config/bundles.php',
        // Une propriété non initialisée n'est pas sérialisée : l'API omet ainsi les
        // champs SFTP d'une destination S3, et inversement.
        RestoreDefaultNullToNullableTypePropertyRector::class => [
            __DIR__.'/src/Api/Resource/BackupDestinationResource.php',
        ],
        // Ces méthodes vides portent #[LiveListener] : leur appel suffit à re-rendre le
        // composant quand le statut d'une tâche change.
        RemoveEmptyClassMethodRector::class => [
            __DIR__.'/src/Twig/Components/BackupTasks/HistoryTable.php',
            __DIR__.'/src/Twig/Components/BackupTasks/TaskTable.php',
        ],
    ])
    ->withPhpSets()
    ->withComposerBased(doctrine: true, phpunit: true, symfony: true)
    ->withAttributesSets()
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true);
