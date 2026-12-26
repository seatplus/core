<?php

use Acme\ExamplePlugin\Http\Controllers\ExampleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'permission:view example plugin'])
    ->get('example-plugin', ExampleController::class)
    ->name('example-plugin.index');
