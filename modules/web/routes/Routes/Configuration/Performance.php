<?php

use Illuminate\Support\Facades\Route;
use Seatplus\Auth\Enums\AuthPermission;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Web\Http\Controllers\Configuration\PerformanceController;

Route::middleware([CheckAuthorization::using(AuthPermission::Superuser)])
    ->prefix('performance')
    ->controller(PerformanceController::class)
    ->group(function () {
        Route::get('/', 'index')
            ->name('performance.index');
    });
