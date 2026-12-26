<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\ValueObject\PhpVersion;
use RectorLaravel\Rector\Coalesce\ApplyDefaultInsteadOfNullCoalesceRector;
use RectorLaravel\Rector\PropertyFetch\OptionalToNullsafeOperatorRector;
use RectorLaravel\Set\LaravelSetList;

return static function (RectorConfig $rectorConfig): void {
    // here we can define, what sets of rules will be applied
    // tip: use "SetList" class to autocomplete sets
    $rectorConfig->sets([
        LaravelSetList::LARAVEL_100,
        LaravelSetList::LARAVEL_CODE_QUALITY,
        // Rector removed the per-version constants from SetList, but still ships the sets.
        __DIR__.'/../../vendor/rector/rector/config/set/php81.php',
    ]);
    // paths to refactor; solid alternative to CLI arguments
    $rectorConfig->paths([__DIR__.'/src', __DIR__.'/tests']);

    // is your PHP version different from the one you refactor to? [default: your PHP version], uses PHP_VERSION_ID format
    $rectorConfig->phpVersion(PhpVersion::PHP_81);

    $rectorConfig->skip([
        // data_get() evaluates its default eagerly and ignores it when the key holds null.
        ApplyDefaultInsteadOfNullCoalesceRector::class,
        // ESI omits empty fields: optional() returns null for them, ?-> raises a warning.
        OptionalToNullsafeOperatorRector::class,
        ArrayToFirstClassCallableRector::class => [
            __DIR__.'/src/Http/Controllers/AccessControl/ControlGroupsController.php',
            __DIR__.'/src/Http/Controllers/Shared/ManualLocationController.php',
        ],
    ]);

    // register single rule
    // $rectorConfig->rule(TypedPropertyRector::class);
};
