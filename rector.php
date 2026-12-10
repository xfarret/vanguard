<?php

declare(strict_types=1);

use Rector\CodingStyle\Rector\String_\SimplifyQuoteEscapeRector;
use Rector\CodingStyle\Rector\Use_\SeparateMultiUseImportsRector;
use Rector\Config\RectorConfig;
use Rector\CustomRules\ReplaceModelAttributesRector;
use Rector\EarlyReturn\Rector\If_\ChangeIfElseValueAssignToEarlyReturnRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\EarlyReturn\Rector\Return_\PreparedValueToEarlyReturnRector;
use Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\Expr\AppEnvironmentComparisonToParameterRector;
use RectorLaravel\Rector\MethodCall\EloquentWhereTypeHintClosureParameterRector;
use RectorLaravel\Rector\MethodCall\UseComponentPropertyWithinCommandsRector;
use RectorLaravel\Rector\MethodCall\ValidationRuleArrayStringValueToArrayRector;
use RectorLaravel\Set\LaravelSetList;

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([
        __DIR__ . '/app',
        __DIR__ . '/tests',
    ]);

    $rectorConfig->rules([
        // Custom
        ReplaceModelAttributesRector::class,

        // Laravel Rules
        AddGenericReturnTypeToRelationsRector::class,
        AppEnvironmentComparisonToParameterRector::class,
        EloquentWhereTypeHintClosureParameterRector::class,
        MigrateToSimplifiedAttributeRector::class,
        UseComponentPropertyWithinCommandsRector::class,
        ValidationRuleArrayStringValueToArrayRector::class,

        // Rector Rules
        SafeDeclareStrictTypesRector::class,
        ClassPropertyAssignToConstructorPromotionRector::class,
        SeparateMultiUseImportsRector::class,
        SimplifyQuoteEscapeRector::class,

        // Rector 2 dropped the EARLY_RETURN and INSTANCEOF sets; their remaining rules are listed here.
        ChangeIfElseValueAssignToEarlyReturnRector::class,
        PreparedValueToEarlyReturnRector::class,
        RemoveAlwaysElseRector::class,
        FlipNegatedTernaryInstanceofRector::class,
        // WrapEncapsedVariableInCurlyBracesRector was removed in Rector 2:
        // Pint's explicit_string_variable rule (pint.json) does the same.
    ]);

    $rectorConfig->sets([
        // NAMING was dropped by Rector 2 (deprecated: it caused conflicting names).
        SetList::CARBON,
        SetList::DEAD_CODE,
        SetList::CODE_QUALITY,
        LevelSetList::UP_TO_PHP_84,
        SetList::TYPE_DECLARATION,
        LaravelSetList::ARRAY_STR_FUNCTIONS_TO_STATIC_CALL,
        LaravelSetList::LARAVEL_100,
        LaravelSetList::LARAVEL_110,
        LaravelSetList::LARAVEL_CODE_QUALITY,
    ]);

    $rectorConfig->skip([
        ReadOnlyPropertyRector::class,
        // TODO - Fix the readonly changes this makes that are problematic.

        // New findings after the Rector 1 -> 2 upgrade (107 files on 2026-12-10).
        // Skipped to keep the Laravel upgrade focused; to review in a dedicated pass
        // once on Laravel 13 (see docs/upgrade-laravel-13-todo.md).
        \Rector\Carbon\Rector\FuncCall\DateFuncCallToCarbonRector::class,
        \Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector::class,
        \Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector::class,
        \Rector\Php70\Rector\FunctionLike\ExceptionHandlerTypehintRector::class,
        \Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector::class,
        \Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector::class,
        \Rector\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector::class,
        \Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector::class,
        \Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector::class,
        \Rector\TypeDeclaration\Rector\FuncCall\AddArrowFunctionParamArrayWhereDimFetchRector::class,
        \RectorLaravel\Rector\ArrayDimFetch\ServerVariableToRequestFacadeRector::class,
        \RectorLaravel\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector::class,
        \RectorLaravel\Rector\ClassMethod\RelationTableStringToPivotClassRector::class,
        \RectorLaravel\Rector\Class_\ReplaceQueueTraitsWithQueueableRector::class,
        \RectorLaravel\Rector\FuncCall\AppToResolveRector::class,
        \RectorLaravel\Rector\FuncCall\SleepFuncToSleepStaticCallRector::class,
        \RectorLaravel\Rector\FuncCall\UnlinkFuncCallToFileFacadeDeleteRector::class,
        \RectorLaravel\Rector\MethodCall\EloquentOrderByToLatestOrOldestRector::class,
        \RectorLaravel\Rector\MethodCall\RedirectRouteToToRouteHelperRector::class,
        \RectorLaravel\Rector\StaticCall\CarbonToDateFacadeRector::class,
        \RectorLaravel\Rector\StaticCall\DispatchToHelperFunctionsRector::class,
    ]);

    $rectorConfig->importNames();

    // File cache is the default storage in Rector 2 (cacheClass() was removed).
    $rectorConfig->cacheDirectory('./storage/rector/cache');
};
