<?php

declare(strict_types=1);

use Rector\Carbon\Rector\FuncCall\DateFuncCallToCarbonRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\CodingStyle\Rector\String_\SimplifyQuoteEscapeRector;
use Rector\CodingStyle\Rector\Use_\SeparateMultiUseImportsRector;
use Rector\Config\RectorConfig;
use Rector\CustomRules\ReplaceModelAttributesRector;
use Rector\DeadCode\Rector\MethodCall\RemoveNullArgOnNullDefaultParamRector;
use Rector\EarlyReturn\Rector\If_\ChangeIfElseValueAssignToEarlyReturnRector;
use Rector\EarlyReturn\Rector\If_\RemoveAlwaysElseRector;
use Rector\EarlyReturn\Rector\Return_\PreparedValueToEarlyReturnRector;
use Rector\Instanceof_\Rector\Ternary\FlipNegatedTernaryInstanceofRector;
use Rector\Php70\Rector\FunctionLike\ExceptionHandlerTypehintRector;
use Rector\Php74\Rector\Closure\ClosureToArrowFunctionRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;
use Rector\TypeDeclaration\Rector\ClassMethod\StrictArrayParamDimFetchRector;
use Rector\TypeDeclaration\Rector\Closure\ClosureReturnTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrayFunctionClosureParamTypeRector;
use Rector\TypeDeclaration\Rector\FuncCall\AddArrowFunctionParamArrayWhereDimFetchRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\ArrayDimFetch\ServerVariableToRequestFacadeRector;
use RectorLaravel\Rector\Class_\ReplaceQueueTraitsWithQueueableRector;
use RectorLaravel\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector;
use RectorLaravel\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector;
use RectorLaravel\Rector\ClassMethod\MigrateToSimplifiedAttributeRector;
use RectorLaravel\Rector\ClassMethod\RelationTableStringToPivotClassRector;
use RectorLaravel\Rector\Expr\AppEnvironmentComparisonToParameterRector;
use RectorLaravel\Rector\FuncCall\AppToResolveRector;
use RectorLaravel\Rector\FuncCall\SleepFuncToSleepStaticCallRector;
use RectorLaravel\Rector\FuncCall\UnlinkFuncCallToFileFacadeDeleteRector;
use RectorLaravel\Rector\MethodCall\EloquentOrderByToLatestOrOldestRector;
use RectorLaravel\Rector\MethodCall\EloquentWhereTypeHintClosureParameterRector;
use RectorLaravel\Rector\MethodCall\RedirectRouteToToRouteHelperRector;
use RectorLaravel\Rector\MethodCall\UseComponentPropertyWithinCommandsRector;
use RectorLaravel\Rector\MethodCall\ValidationRuleArrayStringValueToArrayRector;
use RectorLaravel\Rector\StaticCall\CarbonToDateFacadeRector;
use RectorLaravel\Rector\StaticCall\DispatchToHelperFunctionsRector;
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
        DateFuncCallToCarbonRector::class,
        FunctionFirstClassCallableRector::class,
        RemoveNullArgOnNullDefaultParamRector::class,
        ExceptionHandlerTypehintRector::class,
        ClosureToArrowFunctionRector::class,
        ArrayToFirstClassCallableRector::class,
        StrictArrayParamDimFetchRector::class,
        ClosureReturnTypeRector::class,
        AddArrayFunctionClosureParamTypeRector::class,
        AddArrowFunctionParamArrayWhereDimFetchRector::class,
        ServerVariableToRequestFacadeRector::class,
        MakeModelAttributesAndScopesProtectedRector::class,
        RelationTableStringToPivotClassRector::class,
        ReplaceQueueTraitsWithQueueableRector::class,
        AppToResolveRector::class,
        SleepFuncToSleepStaticCallRector::class,
        UnlinkFuncCallToFileFacadeDeleteRector::class,
        EloquentOrderByToLatestOrOldestRector::class,
        RedirectRouteToToRouteHelperRector::class,
        CarbonToDateFacadeRector::class,
        DispatchToHelperFunctionsRector::class,
    ]);

    $rectorConfig->importNames();

    // File cache is the default storage in Rector 2 (cacheClass() was removed).
    $rectorConfig->cacheDirectory('./storage/rector/cache');
};
