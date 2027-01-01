<?php

use Illuminate\Support\Facades\Route;
use Seatplus\Auth\Http\Middleware\CheckAuthorization;
use Seatplus\Web\Enums\WebPermission;
use Seatplus\Web\Http\Controllers\Employment\ObservationController;

// Observation during employment — the evolution of member compliance. Gated by the compliance
// permission + director role (superuser bypasses).
Route::middleware(CheckAuthorization::class.':'.WebPermission::ViewMemberCompliance->value.',director')
    ->controller(ObservationController::class)
    ->group(function () {
        Route::get('', 'index')->name('employment.observe');
        Route::get('/{corporation_id}/member/{user}', 'member')->name('employment.observe.member');
        Route::get('/{corporation_id}/member/{user}/assets/location/{location_id}', 'location')->name('employment.observe.member.location');
        Route::get('/{corporation_id}/member/{user}/assets/item/{item_id}', 'item')->name('employment.observe.member.item');
        Route::get('/{corporation_id}/member/{user}/contracts/{contract_id}', 'contract')->name('employment.observe.member.contract');
    });
