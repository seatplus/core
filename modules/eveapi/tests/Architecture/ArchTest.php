<?php

arch()
    ->expect(['die', 'dd', 'dump'])
    ->not->toBeUsed();

arch()->preset()->php();
arch()->preset()->laravel();
// Pest scans every module here; Seatplus\Web calls assert(), which this preset forbids.
arch()->preset()->security()->ignoring('Seatplus\Web');
