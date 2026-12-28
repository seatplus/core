<?php

use Illuminate\Contracts\Queue\ShouldQueue;

arch()
    ->expect(['die', 'dd', 'dump'])
    ->not->toBeUsed();

arch()->preset()->php();
arch()->preset()->laravel();
// Pest scans every module here, but this preset only ever covered eveapi.
arch()->preset()->security()->ignoring(['Seatplus\Auth', 'Seatplus\Web']);

arch('only esi-client and Socialite read a JWT')
    ->expect('Firebase\JWT')
    ->not->toBeUsedIn(['Seatplus\Eveapi', 'Seatplus\Auth', 'Seatplus\Web']);

// Laravel runs the next job of a chain at once if it is not queued, and its batch never finishes.
arch('every job is queued')
    ->expect('Seatplus\Eveapi\Jobs')
    ->classes()
    ->toImplement(ShouldQueue::class)
    ->ignoring('Seatplus\Eveapi\Jobs\Middleware');
