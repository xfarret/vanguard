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
        // Empty on purpose: the #[LiveListener] attribute re-renders the table when a task status changes.
        RemoveEmptyClassMethodRector::class => [
            __DIR__.'/src/Twig/Components/BackupTasks/HistoryTable.php',
            __DIR__.'/src/Twig/Components/BackupTasks/TaskTable.php',
        ],
        // Left uninitialized on purpose: the serializer leaves these fields out of the JSON, as Laravel did.
        RestoreDefaultNullToNullableTypePropertyRector::class => [
            __DIR__.'/src/Api/Resource/BackupDestinationResource.php',
        ],
    ])
    ->withPhpSets()
    ->withComposerBased(doctrine: true, phpunit: true, symfony: true)
    ->withAttributesSets()
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true);
