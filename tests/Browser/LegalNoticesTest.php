<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

it('leads from the login page to the legal notices and back', function (string $device) {
    $page = deviceVisit($device, '/login');
    $page->waitForText('Sign in');
    $page->click('Legal notices');
    $page->waitForText('trademarks or registered trademarks of CCP hf.');

    $page->click('Show the license of Seatplus');
    $page->waitForText('Permission is hereby granted, free of charge');
    $page->click('Show the license of Inter');
    $page->waitForText('SIL OPEN FONT LICENSE');

    expect(firstLevelHeadings($page))->toBe(['Legal notices'])
        ->and(sidewaysOverflow($page))->toBe([0, 0]);
    snap($page, "legal-notices-{$device}");

    $page->click('Go back home');
    $page->waitForText('Sign in');
    $page->assertNoSmoke();
})->with(['desktop', 'iphone']);

it('shows the licenses of the bundled libraries', function () {
    $page = visit('/legal-notices');
    $page->click('Show the licenses of the libraries');
    $page->waitForText('@inertiajs/vue3');
    $page->assertSee('chart.js');
});

it('links the legal notices from the user settings', function () {
    actingAsCharacter();

    $page = visit(route('user.settings', absolute: false));
    $page->waitForText('Show the legal notices');
    $page->click('Show the legal notices');
    $page->waitForText('trademarks or registered trademarks of CCP hf.');
    $page->assertNoSmoke();
});
