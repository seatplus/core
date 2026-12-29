<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php85\Rector\Property\AddOverrideAttributeToOverriddenPropertiesRector;
use RectorLaravel\Rector\ClassMethod\MakeModelAttributesAndScopesProtectedRector;
use RectorLaravel\Rector\ClassMethod\ScopeNamedClassMethodToScopeAttributedClassMethodRector;
use RectorLaravel\Rector\Coalesce\ApplyDefaultInsteadOfNullCoalesceRector;
use RectorLaravel\Rector\FuncCall\DispatchNonShouldQueueToDispatchSyncRector;
use RectorLaravel\Rector\FuncCall\SleepFuncToSleepStaticCallRector;
use RectorLaravel\Rector\PropertyFetch\OptionalToNullsafeOperatorRector;
use RectorLaravel\Rector\StaticCall\DispatchToHelperFunctionsRector;
use RectorLaravel\Set\LaravelLevelSetList;
use RectorLaravel\Set\LaravelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/modules/auth',
        __DIR__.'/modules/eveapi',
        __DIR__.'/modules/web',
    ])
    ->withPhpSets()
    ->withSets([
        // Larastan does not read #[Table], and attributes on commands are visible to plugins.
        LaravelLevelSetList::UP_TO_LARAVEL_130_WITHOUT_ATTRIBUTES,
        LaravelSetList::LARAVEL_CODE_QUALITY,
    ])
    ->withSkip([
        __DIR__.'/modules/*/build/*',
        // Would guard the properties of Laravel's classes, which can change in any release.
        AddOverrideAttributeToOverriddenPropertiesRector::class,
        // data_get() evaluates its default eagerly and ignores it when the key holds null.
        ApplyDefaultInsteadOfNullCoalesceRector::class,
        // ESI omits empty fields: optional() returns null for them, ?-> raises a warning.
        OptionalToNullsafeOperatorRector::class,
        // Plugins and other modules may call scopes and attributes of the models directly.
        MakeModelAttributesAndScopesProtectedRector::class,
        ScopeNamedClassMethodToScopeAttributedClassMethodRector::class,
        // Job::dispatch() is the style of Laravel and of this code.
        DispatchToHelperFunctionsRector::class,
        DispatchNonShouldQueueToDispatchSyncRector::class,
        // Migrations name classes as strings, because they must not depend on application code.
        StringClassNameToClassConstantRector::class => [__DIR__.'/modules/*/database/migrations/*'],
        // Queued jobs of older versions lack the property and need its default.
        ClassPropertyAssignToConstructorPromotionRector::class => [__DIR__.'/modules/eveapi/src/Jobs/Seatplus/Batch/CharacterBatchJob.php'],
        // These tests wait for other processes, so the time has to pass for real.
        SleepFuncToSleepStaticCallRector::class => [__DIR__.'/modules/eveapi/tests'],
    ]);
