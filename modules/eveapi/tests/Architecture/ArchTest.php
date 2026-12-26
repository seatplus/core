<?php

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
