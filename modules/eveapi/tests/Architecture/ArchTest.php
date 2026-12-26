<?php

arch()
    ->expect(['die', 'dd', 'dump'])
    ->not->toBeUsed();

arch()->preset()->php();
arch()->preset()->laravel();
// Pest scans every module here, but this preset only ever covered eveapi.
arch()->preset()->security()->ignoring(['Seatplus\Auth', 'Seatplus\Web']);
